<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\AuthorizesCustomerEvent;
use App\Http\Controllers\Controller;
use App\Http\Controllers\CustomerGuestController;
use App\Models\Event;
use App\Models\User;
use App\Services\Events\EventNextAction;
use App\Services\Events\EventSummary;
use App\Services\Events\GuestBook;
use App\Services\Events\GuestImport;
use App\Services\Tenancy\WorkspaceAccess;
use App\Support\DeviceApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Workflow 03 for the Android app: guest list, guest details, add / edit / remove and
 * Import Guests, over the same GuestBook / GuestImport services, authorization and rules
 * as the website. Reads need `event.view`; writes `event.update` and an active event.
 */
class CustomerGuestsController extends Controller
{
    use AuthorizesCustomerEvent;

    public const PER_PAGE = 30;

    public function __construct(private GuestBook $book, private GuestImport $imports) {}

    public function index(Request $request, string $event, WorkspaceAccess $access, EventSummary $summary): JsonResponse
    {
        [, $row, $language, $canEdit] = $this->context($request, $event, $access);
        $search = GuestBook::search($request->query('q'));
        $filter = GuestBook::filter($request->query('pass'));
        $page = $this->book->page((int) $row->id, $search, $filter, max(1, $request->integer('page', 1)), self::PER_PAGE);

        return DeviceApiResponse::success('Guests.', [
            'event' => ['id' => (int) $row->id, 'name' => (string) $row->event_name, 'status' => (string) $row->status],
            'totals' => $this->book->summary((int) $row->id),
            'guests' => array_map(fn (object $guest) => GuestBook::row($guest, $language), $page->items()),
            'search' => $search,
            'filter' => $filter,
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
            'can_edit' => $canEdit,
            'next' => $this->next($row, $summary, $language),
        ]);
    }

    public function show(Request $request, string $event, string $guest, WorkspaceAccess $access): JsonResponse
    {
        [, $row, $language, $canEdit] = $this->context($request, $event, $access);
        $details = $this->book->details((int) $row->id, $this->guestId($guest), $language);
        abort_if($details === null, 404);

        return DeviceApiResponse::success('Guest.', ['guest' => $details, 'can_edit' => $canEdit]);
    }

    public function store(Request $request, string $event, WorkspaceAccess $access, EventSummary $summary): JsonResponse
    {
        [$user, $row, $language] = $this->context($request, $event, $access, true);
        $key = is_string($request->input('request_key')) ? $request->input('request_key') : null;
        $result = $this->book->add((int) $row->id, (int) $user->getKey(), $request->only(['name', 'phone_number', 'pass_type', 'allowed_entries']), $request->boolean('allow_duplicate'), $key);
        if ($result['status'] !== 'saved') {
            return $this->refused($result, $language);
        }
        $guest = $result['guest'];

        return DeviceApiResponse::success(__('guest_book.notices.added', ['name' => $guest->name], $language), [
            'guest' => GuestBook::row($guest, $language),
            'replayed' => (bool) ($result['replayed'] ?? false),
            'totals' => $this->book->summary((int) $row->id),
            'next' => $this->next($row, $summary, $language),
        ], ($result['replayed'] ?? false) ? 200 : 201);
    }

    public function update(Request $request, string $event, string $guest, WorkspaceAccess $access): JsonResponse
    {
        [$user, $row, $language] = $this->context($request, $event, $access, true);
        $id = $this->guestId($guest);
        abort_unless(DB::table('guests')->where('event_id', $row->id)->where('id', $id)->exists(), 404);
        $result = $this->book->update((int) $row->id, (int) $user->getKey(), $id, $request->only(['name', 'phone_number', 'pass_type', 'allowed_entries']), $request->boolean('allow_duplicate'));
        if ($result['status'] !== 'saved') {
            return $this->refused($result, $language);
        }

        return DeviceApiResponse::success(__('guest_book.notices.updated', ['name' => $result['guest']->name], $language), [
            'guest' => $this->book->details((int) $row->id, $id, $language),
            'totals' => $this->book->summary((int) $row->id),
        ]);
    }

    public function destroy(Request $request, string $event, string $guest, WorkspaceAccess $access): JsonResponse
    {
        [$user, $row, $language] = $this->context($request, $event, $access, true);
        $id = $this->guestId($guest);
        $name = DB::table('guests')->where('event_id', $row->id)->where('id', $id)->value('name');
        abort_if($name === null, 404);
        if (! $request->boolean('confirm')) {
            return DeviceApiResponse::error(__('guest_book.remove_dialog.title', [], $language), 422, ['confirm' => [__('guest_book.remove_dialog.title', [], $language)]]);
        }
        $result = $this->book->remove((int) $row->id, (int) $user->getKey(), $id);
        if ($result !== 'removed') {
            return DeviceApiResponse::error($result === 'locked' ? __('guest_book.errors.locked', [], $language) : __('guest_book.remove_dialog.admitted', [], $language), 409);
        }

        return DeviceApiResponse::success(__('guest_book.notices.removed', ['name' => $name], $language), ['totals' => $this->book->summary((int) $row->id)]);
    }

    /** Checks an uploaded file (multipart "file") or a pasted list ("text"). Nothing is saved. */
    public function preview(Request $request, string $event, WorkspaceAccess $access): JsonResponse
    {
        [$user, $row, $language] = $this->context($request, $event, $access, true);
        $paste = $request->input('mode') === 'paste';
        if ($paste) {
            $read = $this->imports->readText($request->input('text'));
            $label = __('guest_book.import_page.pasted', [], $language);
        } else {
            $file = $request->file('file');
            $read = $this->imports->readFile($file);
            $label = $file === null ? '' : (string) $file->getClientOriginalName();
        }
        if ($read['error'] !== null) {
            return DeviceApiResponse::error(__('guest_book.import_page.errors.'.$read['error'], [], $language), 422, ['file' => [__('guest_book.import_page.errors.'.$read['error'], [], $language)]]);
        }
        $preview = $this->imports->preview((int) $row->id, (int) $user->getKey(), $read['rows'], $paste ? 'paste' : 'file', $label);
        $i = fn (string $key, array $replace = []) => __('guest_book.import_page.'.$key, $replace, $language);
        $rows = [];
        foreach ($preview['rows'] as $item) {
            if ($item['status'] === 'ready') {
                continue;
            }
            $rows[] = [
                'row' => $item['row'],
                'status' => $item['status'],
                'title' => ($paste ? $i('line', ['row' => $item['row']]) : $i('row', ['row' => $item['row']])).' · '.$i('problems.'.$item['status']),
                'guest' => trim($item['name'].($item['phone'] !== '' ? ' · '.$item['phone'] : '')),
                'reason' => match ($item['status']) {
                    'invalid' => implode(' ', array_map(fn ($field) => $i('field_errors.'.$field), $item['errors'])),
                    'possible' => $i('reasons.'.$item['reason']),
                    default => $i('reasons.'.$item['status']),
                },
            ];
            if (count($rows) >= 200) {
                break;
            }
        }
        $counts = $preview['counts'];

        return DeviceApiResponse::success('Preview.', [
            'token' => $preview['token'],
            'label' => $preview['label'],
            'source' => $preview['source'],
            'counts' => $counts + ['review' => $counts['possible'] + $counts['invalid'] + $counts['skipped']],
            'labels' => [
                'rows' => trans_choice('guest_book.import_page.row_count', $counts['rows'], ['count' => number_format($counts['rows'])], $language),
                'review' => $counts['possible'] + $counts['invalid'] + $counts['skipped'] > 0
                    ? trans_choice('guest_book.import_page.review_notice', $counts['possible'] + $counts['invalid'] + $counts['skipped'], ['count' => $counts['possible'] + $counts['invalid'] + $counts['skipped']], $language) : null,
                'confirm' => $counts['ready'] > 0 ? trans_choice('guest_book.import_page.confirm', $counts['ready'], ['count' => number_format($counts['ready'])], $language) : null,
                'confirm_with_possible' => $counts['possible'] > 0 ? trans_choice('guest_book.import_page.confirm', $counts['ready'] + $counts['possible'], ['count' => number_format($counts['ready'] + $counts['possible'])], $language) : null,
            ],
            'rows' => $rows,
        ]);
    }

    public function confirm(Request $request, string $event, WorkspaceAccess $access, EventSummary $summary): JsonResponse
    {
        [$user, $row, $language] = $this->context($request, $event, $access, true);
        $result = $this->imports->confirm((int) $row->id, (int) $user->getKey(), $request->input('token'), $request->boolean('include_possible'));
        if ($result['status'] !== 'imported') {
            return DeviceApiResponse::error(__('guest_book.import_page.errors.'.$result['status'], [], $language), 409);
        }
        $message = trans_choice('guest_book.notices.imported', $result['created'], ['count' => $result['created']], $language);
        if ($result['skipped'] > 0) {
            $message .= ' '.trans_choice('guest_book.notices.not_imported', $result['skipped'], ['count' => $result['skipped']], $language);
        }

        return DeviceApiResponse::success($message, [
            'created' => $result['created'],
            'skipped' => $result['skipped'],
            'totals' => $this->book->summary((int) $row->id),
            'next' => $this->next($row, $summary, $language),
        ]);
    }

    /** The CSV sample as text, so the app can save it with the system file picker. */
    public function sample(Request $request, string $event, WorkspaceAccess $access): JsonResponse
    {
        $this->context($request, $event, $access);

        return DeviceApiResponse::success('Sample.', [
            'filename' => 'guest-import-template.csv',
            'mime' => 'text/csv',
            'content' => CustomerGuestController::sampleCsvBody(),
        ]);
    }

    /** Field errors, duplicate warnings and the offline lock, as the app shows them. */
    private function refused(array $result, string $language): JsonResponse
    {
        return match ($result['status']) {
            'duplicate' => DeviceApiResponse::error(__('guest_book.form.duplicate.'.$result['duplicate'], [], $language), 409, ['duplicate' => [$result['duplicate']]]),
            'locked' => DeviceApiResponse::error(__('guest_book.errors.locked', [], $language), 409),
            default => DeviceApiResponse::error(__('guest_book.form.check_fields', [], $language), 422, collect($result['errors'] ?? [])
                ->mapWithKeys(fn (string $field) => [$field === 'allowed_below_used' ? 'allowed_entries' : $field => [__('guest_book.errors.'.$field, [], $language)]])->all()),
        };
    }

    /** The shared next action (EventNextAction), with the website link for invitation and sharing steps. */
    private function next(object $row, EventSummary $summary, string $language): ?array
    {
        ['next' => $next] = $summary->forEvent($row);
        $key = $next['action'];
        if ($row->status !== Event::STATUS_ACTIVE || in_array($key, ['add_guests', 'manage_event', 'choose_design'], true)) {
            return null;
        }
        $count = match ($key) {
            'continue_sending' => $next['counts']['remaining'],
            'share_new_guests' => $next['counts']['new_guests'],
            default => $next['counts']['guests'],
        };

        return [
            'action' => $key,
            'activity' => $next['activity'],
            'title' => __('customer_events.next.'.$key.'.title', [], $language),
            'body' => trans_choice('customer_events.next.'.$key.'.body', max(1, $count), ['count' => number_format($count)], $language),
            'button' => __('customer_events.next.'.$key.'.action', [], $language),
            'url' => EventNextAction::url((int) $row->id, $next),
        ];
    }

    private function guestId(string $guest): int
    {
        abort_unless(preg_match('/\A[1-9][0-9]{0,18}\z/', $guest) === 1, 404);

        return (int) $guest;
    }

    /** @return array{0: User, 1: object, 2: string, 3: bool} */
    private function context(Request $request, string $event, WorkspaceAccess $access, bool $write = false): array
    {
        $user = $this->authorizedCustomer($request);
        $connection = DB::connection();
        $row = $this->authorizedEvent($connection, $user, $event, $access);
        $allowed = $access->allows($connection, (int) $user->getKey(), (int) $row->workspace_id, 'event.update', (int) $row->id);
        $language = $request->input('language', $request->header('X-App-Language', $user->preferred_language));
        $language = in_array($language, User::SUPPORTED_LANGUAGES, true) ? $language : 'sw';
        if ($write) {
            abort_unless($allowed, 404);
            if ($row->status !== Event::STATUS_ACTIVE) {
                abort(response()->json(['success' => false, 'message' => __('guest_book.form.closed', [], $language), 'errors' => (object) []], 409, DeviceApiResponse::headers()));
            }
        }

        return [$user, $row, $language, $allowed && $row->status === Event::STATUS_ACTIVE];
    }
}
