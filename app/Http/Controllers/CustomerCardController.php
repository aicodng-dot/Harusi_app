<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesCustomerEvent;
use App\Models\Event;
use App\Services\Invitations\Cards\CardDesigns;
use App\Services\Invitations\Cards\CardTemplates;
use App\Services\Invitations\InvitationStudio;
use App\Services\Tenancy\WorkspaceAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Workflow 04 Invitation Card workspace on the website: one page that shows the 27
 * designs or opens the editor directly (saved design, or the restored draft). The
 * editor talks to the JSON endpoints below; the Android app uses the same CardDesigns
 * service through Api\CustomerCardController.
 */
class CustomerCardController extends Controller
{
    use AuthorizesCustomerEvent;

    public function __construct(private CardDesigns $cards, private InvitationStudio $studio) {}

    /** Invitation Card: draft -> editor, saved design -> editor, otherwise the gallery. */
    public function show(Request $request, string $event, WorkspaceAccess $access): Response
    {
        return $this->page($request, $event, $access, null);
    }

    /** The gallery itself (Change design / Upload your own from the editor or dashboard). */
    public function designs(Request $request, string $event, WorkspaceAccess $access): Response
    {
        return $this->page($request, $event, $access, 'gallery');
    }

    public function state(Request $request, string $event, WorkspaceAccess $access): JsonResponse
    {
        [, $row, $language] = $this->context($request, $event, $access);

        return $this->ok('', ['state' => $this->cards->state($this->studio->event((int) $row->id), $language)]);
    }

    public function draft(Request $request, string $event, WorkspaceAccess $access): JsonResponse
    {
        [$user, $row, $language] = $this->context($request, $event, $access, true);
        $full = $this->studio->event((int) $row->id);
        $expected = $request->input('revision');
        $result = $this->cards->saveDraft($full, (int) $user->getKey(), $request->input('document'), max(0, $request->integer('base_version')),
            is_numeric($expected) ? (int) $expected : null, $request->boolean('force'));

        return match ($result['status']) {
            'saved' => $this->ok(__('invitation_card.draft_saved', [], $language), ['revision' => $result['revision']]),
            'conflict' => $this->fail(__('invitation_card.conflict_draft', [], $language), 409, ['draft' => $result['draft']]),
            default => $this->fail(__('invitation_card.invalid', [], $language), 422, ['errors' => $result['errors']]),
        };
    }

    public function discard(Request $request, string $event, WorkspaceAccess $access): JsonResponse
    {
        [, $row, $language] = $this->context($request, $event, $access, true);
        $this->cards->discardDraft($row);

        return $this->ok(__('invitation_card.draft_discarded', [], $language), []);
    }

    public function save(Request $request, string $event, WorkspaceAccess $access): JsonResponse
    {
        [$user, $row, $language] = $this->context($request, $event, $access, true);
        $full = $this->studio->event((int) $row->id);
        $expected = $request->input('version');
        $result = $this->cards->save($full, (int) $user->getKey(), $request->input('document'), is_numeric($expected) ? (int) $expected : null);

        return match ($result['status']) {
            'saved' => $this->ok(__('invitation_card.saved', [], $language), [
                'version' => $result['version'],
                'warnings' => $result['warnings'],
                'next' => $this->cards->next($full, $language),
            ]),
            'conflict' => $this->fail(__('invitation_card.conflict_saved', [], $language), 409, ['saved' => $result['saved']]),
            default => $this->fail(__('invitation_card.invalid', [], $language), 422, ['errors' => $result['errors']]),
        };
    }

    public function photo(Request $request, string $event, WorkspaceAccess $access): JsonResponse
    {
        [$user, $row, $language] = $this->context($request, $event, $access, true);
        $file = $request->file('photo');
        if ($file === null || is_array($file)) {
            return $this->fail(__('invitation_studio.photo_errors.missing', [], $language), 422);
        }
        try {
            $photo = $this->cards->storePhoto($file, (int) $row->id);
        } catch (InvalidArgumentException $exception) {
            return $this->fail(__('invitation_studio.photo_errors.'.$exception->getMessage(), [], $language), 422);
        }
        $this->studio->activity((int) $row->id, (int) $user->getKey(), 'photo_uploaded');

        return $this->ok('', $photo + ['url' => route('customer.events.invitation.photo', ['event' => $row->id, 'photo' => $photo['id']])]);
    }

    public function artwork(Request $request, string $event, WorkspaceAccess $access): JsonResponse
    {
        [$user, $row, $language] = $this->context($request, $event, $access, true);
        $file = $request->file('artwork');
        if ($file === null || is_array($file)) {
            return $this->fail(__('invitation_card.upload_errors.missing', [], $language), 422);
        }
        try {
            $artwork = $this->cards->storeArtwork($file, (int) $row->id, $language);
        } catch (InvalidArgumentException $exception) {
            return $this->fail(__('invitation_card.upload_errors.'.$exception->getMessage(), [], $language), 422);
        }
        $this->studio->activity((int) $row->id, (int) $user->getKey(), 'artwork_uploaded', null, ['width' => $artwork['width'], 'height' => $artwork['height']]);

        return $this->ok('', $artwork + ['url' => route('customer.events.invitation.photo', ['event' => $row->id, 'photo' => $artwork['id']])]);
    }

    private function page(Request $request, string $event, WorkspaceAccess $access, ?string $view): Response
    {
        [$user, $row, $language] = $this->context($request, $event, $access);
        $full = $this->studio->event((int) $row->id);
        $canEdit = $row->status === Event::STATUS_ACTIVE
            && $access->allows(DB::connection(), (int) $user->getKey(), (int) $row->workspace_id, 'event.update', (int) $row->id);
        $state = $this->cards->state($full, $language);
        $preferred = CardTemplates::isValid($user->preferred_invitation_design ?? null) ? $user->preferred_invitation_design : null;

        return response()->view('customer.invitation_card', [
            'language' => $language,
            'event' => $full,
            'boot' => [
                'event' => ['id' => (int) $full->id, 'name' => (string) $full->event_name],
                'language' => $language,
                'view' => $view ?? $state['open'],
                'canEdit' => $canEdit,
                'state' => $state,
                'library' => $this->cards->library($full, $language, $preferred),
                'urls' => [
                    'state' => route('customer.events.card.state', ['event' => $full->id]),
                    'draft' => route('customer.events.card.draft', ['event' => $full->id]),
                    'save' => route('customer.events.card.save', ['event' => $full->id]),
                    'photo' => route('customer.events.card.photo', ['event' => $full->id]),
                    'artwork' => route('customer.events.card.artwork', ['event' => $full->id]),
                    'photoUrl' => route('customer.events.invitation.photo', ['event' => $full->id, 'photo' => '00000000000000000000000000000000']),
                    'dashboard' => route('customer.events.dashboard', ['event' => $full->id]),
                    'guests' => route('customer.events.guests', ['event' => $full->id]),
                    'pdfWorker' => null,
                ],
                'strings' => trans('invitation_card', [], $language),
            ],
        ])->withHeaders($this->privateEventHeaders());
    }

    /** @return array{0: \App\Models\User, 1: object, 2: string} */
    private function context(Request $request, string $event, WorkspaceAccess $access, bool $write = false): array
    {
        $user = $this->authorizedCustomer($request);
        $connection = DB::connection();
        $row = $this->authorizedEvent($connection, $user, $event, $access);
        $language = CustomerHomeController::language($request, $user);
        if ($write) {
            abort_unless($access->allows($connection, (int) $user->getKey(), (int) $row->workspace_id, 'event.update', (int) $row->id), 404);
            if ($row->status !== Event::STATUS_ACTIVE) {
                abort($this->fail(__('invitation_card.closed', [], $language), 409));
            }
        }

        return [$user, $row, $language];
    }

    private function ok(string $message, array $data): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], 200, $this->privateEventHeaders());
    }

    private function fail(string $message, int $status, array $data = []): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message, 'data' => $data], $status, $this->privateEventHeaders());
    }
}
