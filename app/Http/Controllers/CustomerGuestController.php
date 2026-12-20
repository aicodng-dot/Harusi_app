<?php

namespace App\Http\Controllers;

use App\Exceptions\OfflineEventLockedException;
use App\Http\Controllers\Concerns\AuthorizesCustomerEvent;
use App\Models\Event;
use App\Models\Guest;
use App\Models\User;
use App\Services\Events\CustomerGuests;
use App\Services\Events\EventNextAction;
use App\Services\Events\EventSummary;
use App\Services\Events\GuestBook;
use App\Services\Events\GuestImport;
use App\Services\ExcelExportService;
use App\Services\Invitations\InvitationStudio;
use App\Services\Tenancy\WorkspaceAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Workflow 03 Independent Guest Management on the website: guest list, Add Guest,
 * guest details, edit, remove and Import Guests (file or pasted list). The rules live
 * in GuestBook / GuestImport, shared with the Android API, so both platforms agree.
 *
 * Every request authorizes the account and the event through WorkspaceAccess; writes
 * need `event.update` and an active event. No invitation design is needed.
 */
class CustomerGuestController extends Controller
{
    use AuthorizesCustomerEvent;

    public function __construct(private GuestBook $book, private GuestImport $imports) {}

    public function index(Request $request, string $event, WorkspaceAccess $access, EventSummary $summary): Response
    {
        [$user, $row, $language, $canEdit] = $this->context($request, $event, $access);
        $search = GuestBook::search($request->query('q'));
        $filter = GuestBook::filter($request->query('pass'));
        $guests = $this->book->page((int) $row->id, $search, $filter, max(1, $request->integer('page', 1)));
        $guests->withQueryString();
        ['next' => $next] = $summary->forEvent($row);

        return response()->view('customer.guests.index', [
            'language' => $language,
            'event' => $row,
            'guests' => $guests,
            'rows' => array_map(fn (object $guest) => GuestBook::row($guest, $language), $guests->items()),
            'totals' => $this->book->summary((int) $row->id),
            'search' => $search,
            'filter' => $filter,
            'canEdit' => $canEdit,
            'next' => $this->nextAction($row, $next, $language),
        ])->withHeaders($this->privateEventHeaders());
    }

    public function create(Request $request, string $event, WorkspaceAccess $access): Response
    {
        [, $row, $language, $canEdit] = $this->context($request, $event, $access);

        return $this->form($row, $language, $canEdit, null, ['pass_type' => Guest::PASS_SINGLE], [], null);
    }

    public function store(Request $request, string $event, WorkspaceAccess $access): Response|RedirectResponse
    {
        [$user, $row, $language] = $this->context($request, $event, $access, true);
        $input = $request->only(['name', 'phone_number', 'pass_type', 'allowed_entries']);
        $key = is_string($request->input('request_key')) ? $request->input('request_key') : null;
        $result = $this->book->add((int) $row->id, (int) $user->getKey(), $input, $request->boolean('allow_duplicate'), $key);
        if ($result['status'] !== 'saved') {
            return $this->form($row, $language, true, null, $input, $result['errors'] ?? ($result['status'] === 'locked' ? ['locked'] : []), $result['duplicate'] ?? null, $result['status'] === 'locked' ? 409 : 422);
        }
        $notice = __('guest_book.notices.added', ['name' => $result['guest']->name], $language);
        if ($request->boolean('again')) {
            return redirect()->route('customer.events.guests.create', ['event' => $row->id])->with('guest_notice', $notice)
                ->with('guest_pass', $result['guest']->pass_type);
        }

        return redirect()->route('customer.events.guests', ['event' => $row->id])->with('guest_notice', $notice)->with('guest_added', (int) $result['guest']->id);
    }

    public function show(Request $request, string $event, string $guest, WorkspaceAccess $access): Response
    {
        [, $row, $language, $canEdit] = $this->context($request, $event, $access);
        $details = $this->book->details((int) $row->id, $this->guestId($guest), $language);
        abort_if($details === null, 404);

        return response()->view('customer.guests.show', [
            'language' => $language,
            'event' => $row,
            'guest' => $details,
            'canEdit' => $canEdit,
            'listQuery' => $this->listQuery($request),
        ])->withHeaders($this->privateEventHeaders());
    }

    public function edit(Request $request, string $event, string $guest, WorkspaceAccess $access): Response
    {
        [, $row, $language, $canEdit] = $this->context($request, $event, $access);
        $details = $this->book->details((int) $row->id, $this->guestId($guest), $language);
        abort_if($details === null, 404);

        return $this->form($row, $language, $canEdit, $details, [
            'name' => $details['name'], 'phone_number' => $details['phone'] ?? '',
            'pass_type' => $details['pass_type'], 'allowed_entries' => $details['allowed_entries'],
        ], [], null, 200, $this->listQuery($request));
    }

    public function update(Request $request, string $event, string $guest, WorkspaceAccess $access): Response|RedirectResponse
    {
        [$user, $row, $language] = $this->context($request, $event, $access, true);
        $id = $this->guestId($guest);
        $details = $this->book->details((int) $row->id, $id, $language);
        abort_if($details === null, 404);
        $input = $request->only(['name', 'phone_number', 'pass_type', 'allowed_entries']);
        $result = $this->book->update((int) $row->id, (int) $user->getKey(), $id, $input, $request->boolean('allow_duplicate'));
        if ($result['status'] !== 'saved') {
            return $this->form($row, $language, true, $details, $input, $result['errors'] ?? ($result['status'] === 'locked' ? ['locked'] : []), $result['duplicate'] ?? null, $result['status'] === 'locked' ? 409 : 422, $this->listQuery($request));
        }

        // Back to the same list page, search and filter the customer came from.
        return redirect()->route('customer.events.guests', ['event' => $row->id] + $this->listQuery($request))
            ->with('guest_notice', __('guest_book.notices.updated', ['name' => $result['guest']->name], $language))
            ->with('guest_added', $id);
    }

    public function destroy(Request $request, string $event, string $guest, WorkspaceAccess $access): Response|RedirectResponse
    {
        [$user, $row, $language] = $this->context($request, $event, $access, true);
        $id = $this->guestId($guest);
        $details = $this->book->details((int) $row->id, $id, $language);
        abort_if($details === null, 404);
        abort_unless($request->boolean('confirm'), 422);
        $result = $this->book->remove((int) $row->id, (int) $user->getKey(), $id);
        if ($result !== 'removed') {
            // Refused (already admitted, or an offline scanner holds the event): the details page explains why.
            return response()->view('customer.guests.show', [
                'language' => $language,
                'event' => $row,
                'guest' => $this->book->details((int) $row->id, $id, $language),
                'canEdit' => true,
                'listQuery' => $this->listQuery($request),
                'error' => $result === 'locked' ? __('guest_book.errors.locked', [], $language) : __('guest_book.remove_dialog.admitted', [], $language),
            ], 409)->withHeaders($this->privateEventHeaders());
        }

        return redirect()->route('customer.events.guests', ['event' => $row->id] + $this->listQuery($request))
            ->with('guest_notice', __('guest_book.notices.removed', ['name' => $details['name']], $language));
    }

    /**
     * Bulk delete from the invitation recipients page (JSON). Each guest goes through
     * CustomerGuests::delete(), so admitted guests are refused and the offline lock is respected.
     */
    public function bulkDestroy(Request $request, string $event, WorkspaceAccess $access, CustomerGuests $guests, InvitationStudio $studio): JsonResponse
    {
        [$user, $row] = $this->context($request, $event, $access, true);
        $input = $request->input('guests');
        abort_unless($request->boolean('confirm') && is_array($input) && $input !== [] && count($input) <= 500, 422);
        $ids = array_values(array_unique(array_map(fn ($v) => filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]), $input)));
        abort_if(in_array(false, $ids, true), 422);
        abort_unless(DB::table('guests')->where('event_id', $row->id)->whereIn('id', $ids)->count() === count($ids), 404);
        $deleted = 0;
        $admitted = 0;
        try {
            foreach ($ids as $id) {
                $guests->delete((int) $row->id, (int) $id) === 'admitted' ? $admitted++ : $deleted++;
            }
        } catch (OfflineEventLockedException) {
            return response()->json(['ok' => false, 'locked' => true, 'deleted' => $deleted, 'admitted' => $admitted], 409)->withHeaders($this->privateEventHeaders());
        }
        if ($deleted > 0) {
            $studio->activity((int) $row->id, (int) $user->getKey(), 'guests_deleted', null, ['guests' => $deleted]);
        }

        return response()->json(['ok' => true, 'deleted' => $deleted, 'admitted' => $admitted])->withHeaders($this->privateEventHeaders());
    }

    public function import(Request $request, string $event, WorkspaceAccess $access): Response
    {
        [, $row, $language, $canEdit] = $this->context($request, $event, $access);

        return $this->importPage($row, $language, $canEdit, $request->query('mode') === 'paste' ? 'paste' : 'file');
    }

    /** Checks a file or a pasted list. Nothing is saved until the customer confirms. */
    public function preview(Request $request, string $event, WorkspaceAccess $access): Response
    {
        [$user, $row, $language] = $this->context($request, $event, $access, true);
        $mode = $request->input('mode') === 'paste' ? 'paste' : 'file';
        $text = is_string($request->input('text')) ? $request->input('text') : '';
        if ($mode === 'paste') {
            $read = $this->imports->readText($text);
            $label = __('guest_book.import_page.pasted', [], $language);
        } else {
            $file = $request->file('file');
            $read = $this->imports->readFile($file);
            $label = $file === null ? '' : (string) $file->getClientOriginalName();
        }
        if ($read['error'] !== null) {
            return $this->importPage($row, $language, true, $mode, null, $read['error'], mb_substr($text, 0, 20000), 422);
        }
        $preview = $this->imports->preview((int) $row->id, (int) $user->getKey(), $read['rows'], $mode, $label);

        return $this->importPage($row, $language, true, $mode, $preview, null, mb_substr($text, 0, 20000));
    }

    /** Imports the checked rows once; a repeated submit finds the token used. */
    public function confirm(Request $request, string $event, WorkspaceAccess $access): Response|RedirectResponse
    {
        [$user, $row, $language] = $this->context($request, $event, $access, true);
        $result = $this->imports->confirm((int) $row->id, (int) $user->getKey(), $request->input('token'), $request->boolean('include_possible'));
        if ($result['status'] !== 'imported') {
            return $this->importPage($row, $language, true, 'file', null, $result['status'], '', 409);
        }
        $notice = trans_choice('guest_book.notices.imported', $result['created'], ['count' => $result['created']], $language);
        if ($result['skipped'] > 0) {
            $notice .= ' '.trans_choice('guest_book.notices.not_imported', $result['skipped'], ['count' => $result['skipped']], $language);
        }

        return redirect()->route('customer.events.guests', ['event' => $row->id])->with('guest_notice', $notice);
    }

    public function sample(Request $request, string $event, WorkspaceAccess $access, ExcelExportService $exports): StreamedResponse
    {
        $this->context($request, $event, $access);

        return $exports->downloadGuestImportTemplate();
    }

    /** CSV version of the import template, with a UTF-8 BOM so Excel opens accents correctly. */
    public function sampleCsv(Request $request, string $event, WorkspaceAccess $access): Response
    {
        $this->context($request, $event, $access);

        return response(self::sampleCsvBody(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="guest-import-template.csv"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public static function sampleCsvBody(): string
    {
        $lines = [
            'name,phone_number,pass_type,allowed_entries',
            'Asha Mohamed,0712345678,single,1',
            'John and Mary Michael,0755123456,double,2',
            'Familia ya Mzee Juma,,special,5',
            'Peter James,,,',
        ];

        return "\u{FEFF}".implode("\r\n", $lines)."\r\n";
    }

    // ----- Helpers -----------------------------------------------------------------

    /** The recommended next action, shown on the list only when it leads somewhere new. */
    private function nextAction(object $row, array $next, string $language): ?array
    {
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

    private function form(object $row, string $language, bool $canEdit, ?array $guest, array $input, array $errors, ?string $duplicate, int $status = 200, array $listQuery = []): Response
    {
        $pass = in_array($input['pass_type'] ?? null, [Guest::PASS_SINGLE, Guest::PASS_DOUBLE, Guest::PASS_SPECIAL], true) ? $input['pass_type'] : Guest::PASS_SINGLE;
        if ($guest === null && session('guest_pass') !== null && $errors === [] && $duplicate === null) {
            $pass = in_array(session('guest_pass'), [Guest::PASS_SINGLE, Guest::PASS_DOUBLE, Guest::PASS_SPECIAL], true) ? session('guest_pass') : $pass;
        }
        $entries = (int) ($input['allowed_entries'] ?? 0);

        return response()->view('customer.guests.form', [
            'language' => $language,
            'event' => $row,
            'guest' => $guest,
            'values' => [
                'name' => is_string($input['name'] ?? null) ? mb_substr($input['name'], 0, 120) : '',
                'phone_number' => is_string($input['phone_number'] ?? null) ? mb_substr($input['phone_number'], 0, 40) : '',
                'pass_type' => $pass,
                'allowed_entries' => $pass === Guest::PASS_SPECIAL ? max(Guest::MIN_SPECIAL_ENTRIES, min(Guest::MAX_ALLOWED_ENTRIES, $entries ?: Guest::MIN_SPECIAL_ENTRIES)) : ($pass === Guest::PASS_DOUBLE ? 2 : 1),
            ],
            'errors' => array_values(array_unique($errors)),
            'duplicate' => $duplicate,
            'readOnly' => ! $canEdit,
            'requestKey' => (string) Str::uuid(),
            'listQuery' => $listQuery,
        ], $status)->withHeaders($this->privateEventHeaders());
    }

    private function importPage(object $row, string $language, bool $canEdit, string $mode, ?array $preview = null, ?string $error = null, string $text = '', int $status = 200): Response
    {
        return response()->view('customer.guests.import', [
            'language' => $language,
            'event' => $row,
            'mode' => $mode,
            'preview' => $preview,
            'error' => $error,
            'text' => $text,
            'readOnly' => ! $canEdit,
        ], $status)->withHeaders($this->privateEventHeaders());
    }

    /** Only the list's own query (search, pass filter, page) is carried back. */
    private function listQuery(Request $request): array
    {
        $source = $request->isMethod('GET') ? $request->query() : $request->input();

        return array_filter([
            'q' => GuestBook::search($source['q'] ?? null) ?: null,
            'pass' => ($pass = GuestBook::filter($source['pass'] ?? null)) === 'all' ? null : $pass,
            'page' => ($page = filter_var($source['page'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2, 'max_range' => 100000]])) === false ? null : $page,
        ], fn ($value) => $value !== null);
    }

    private function guestId(string $guest): int
    {
        abort_unless(preg_match('/\A[1-9][0-9]{0,18}\z/', $guest) === 1, 404);

        return (int) $guest;
    }

    /** @return array{0: User, 1: object, 2: string, 3: bool} user, event, language, can edit */
    private function context(Request $request, string $event, WorkspaceAccess $access, bool $write = false): array
    {
        $user = $this->authorizedCustomer($request);
        $connection = DB::connection();
        $row = $this->authorizedEvent($connection, $user, $event, $access);
        $canEdit = $row->status === Event::STATUS_ACTIVE
            && $access->allows($connection, (int) $user->getKey(), (int) $row->workspace_id, 'event.update', (int) $row->id);
        if ($write) {
            abort_unless($access->allows($connection, (int) $user->getKey(), (int) $row->workspace_id, 'event.update', (int) $row->id), 404);
            abort_unless($row->status === Event::STATUS_ACTIVE, 409);
        }

        return [$user, $row, CustomerHomeController::language($request, $user), $canEdit];
    }
}
