<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\AuthorizesCustomerEvent;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\User;
use App\Services\Invitations\Cards\CardDesigns;
use App\Services\Invitations\Cards\CardTemplates;
use App\Services\Invitations\InvitationPhotoStore;
use App\Services\Invitations\InvitationStudio;
use App\Services\Tenancy\WorkspaceAccess;
use App\Support\DeviceApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Workflow 04 for the native Android editor: the same template library, design document,
 * draft / save rules, uploads and next-step guidance as the website (CardDesigns).
 * Reads need `event.view`; writes `event.update` and an active event.
 */
class CustomerCardController extends Controller
{
    use AuthorizesCustomerEvent;

    public function __construct(private CardDesigns $cards, private InvitationStudio $studio) {}

    public function templates(Request $request, string $event, WorkspaceAccess $access): JsonResponse
    {
        [$user, $row, $language] = $this->context($request, $event, $access);
        $preferred = CardTemplates::isValid($user->preferred_invitation_design ?? null) ? $user->preferred_invitation_design : null;

        return DeviceApiResponse::success('Templates.', $this->cards->library($this->studio->event((int) $row->id), $language, $preferred));
    }

    public function show(Request $request, string $event, WorkspaceAccess $access): JsonResponse
    {
        [, $row, $language, $canEdit] = $this->context($request, $event, $access);

        return DeviceApiResponse::success('Invitation card.', [
            'event' => ['id' => (int) $row->id, 'name' => (string) $row->event_name, 'status' => (string) $row->status],
            'state' => $this->cards->state($this->studio->event((int) $row->id), $language),
            'can_edit' => $canEdit,
            'template_version' => CardTemplates::version(),
        ]);
    }

    public function draft(Request $request, string $event, WorkspaceAccess $access): JsonResponse
    {
        [$user, $row, $language] = $this->context($request, $event, $access, true);
        $expected = $request->input('revision');
        $result = $this->cards->saveDraft($this->studio->event((int) $row->id), (int) $user->getKey(), $request->input('document'),
            max(0, $request->integer('base_version')), is_numeric($expected) ? (int) $expected : null, $request->boolean('force'));

        return match ($result['status']) {
            'saved' => DeviceApiResponse::success(__('invitation_card.draft_saved', [], $language), ['revision' => $result['revision']]),
            'conflict' => $this->conflict(__('invitation_card.conflict_draft', [], $language), ['draft' => $result['draft']]),
            default => DeviceApiResponse::error(__('invitation_card.invalid', [], $language), 422, ['document' => $result['errors']]),
        };
    }

    public function discard(Request $request, string $event, WorkspaceAccess $access): JsonResponse
    {
        [, $row, $language] = $this->context($request, $event, $access, true);
        $this->cards->discardDraft($row);

        return DeviceApiResponse::success(__('invitation_card.draft_discarded', [], $language), []);
    }

    public function save(Request $request, string $event, WorkspaceAccess $access): JsonResponse
    {
        [$user, $row, $language] = $this->context($request, $event, $access, true);
        $full = $this->studio->event((int) $row->id);
        $expected = $request->input('version');
        $result = $this->cards->save($full, (int) $user->getKey(), $request->input('document'), is_numeric($expected) ? (int) $expected : null);

        return match ($result['status']) {
            'saved' => DeviceApiResponse::success(__('invitation_card.saved', [], $language), [
                'version' => $result['version'],
                'warnings' => $result['warnings'],
                'next' => $this->cards->next($full, $language),
            ]),
            'conflict' => $this->conflict(__('invitation_card.conflict_saved', [], $language), ['saved' => $result['saved']]),
            default => DeviceApiResponse::error(__('invitation_card.invalid', [], $language), 422, ['document' => $result['errors']]),
        };
    }

    public function photo(Request $request, string $event, WorkspaceAccess $access): JsonResponse
    {
        [$user, $row, $language] = $this->context($request, $event, $access, true);
        $file = $request->file('photo');
        if ($file === null || is_array($file)) {
            return DeviceApiResponse::error(__('invitation_studio.photo_errors.missing', [], $language), 422, ['photo' => [__('invitation_studio.photo_errors.missing', [], $language)]]);
        }
        try {
            $photo = $this->cards->storePhoto($file, (int) $row->id);
        } catch (InvalidArgumentException $exception) {
            $message = __('invitation_studio.photo_errors.'.$exception->getMessage(), [], $language);

            return DeviceApiResponse::error($message, 422, ['photo' => [$message]]);
        }
        $this->studio->activity((int) $row->id, (int) $user->getKey(), 'photo_uploaded');

        return DeviceApiResponse::success('Photo.', $photo, 201);
    }

    public function artwork(Request $request, string $event, WorkspaceAccess $access): JsonResponse
    {
        [$user, $row, $language] = $this->context($request, $event, $access, true);
        $file = $request->file('artwork');
        if ($file === null || is_array($file)) {
            return DeviceApiResponse::error(__('invitation_card.upload_errors.missing', [], $language), 422, ['artwork' => [__('invitation_card.upload_errors.missing', [], $language)]]);
        }
        try {
            $artwork = $this->cards->storeArtwork($file, (int) $row->id, $language);
        } catch (InvalidArgumentException $exception) {
            $message = __('invitation_card.upload_errors.'.$exception->getMessage(), [], $language);

            return DeviceApiResponse::error($message, 422, ['artwork' => [$message]]);
        }
        $this->studio->activity((int) $row->id, (int) $user->getKey(), 'artwork_uploaded', null, ['width' => $artwork['width'], 'height' => $artwork['height']]);

        return DeviceApiResponse::success('Artwork.', $artwork, 201);
    }

    /** A private photo or artwork of this event, for the app's editor. */
    public function image(Request $request, string $event, string $photo, WorkspaceAccess $access, InvitationPhotoStore $photos): BinaryFileResponse
    {
        [, $row] = $this->context($request, $event, $access);
        $path = $photos->path((int) $row->id, $photo);
        abort_if($path === null, 404);

        return response()->file($path, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=31536000, immutable', 'Referrer-Policy' => 'no-referrer']);
    }

    /** 409 with the other device's version, so the app can offer "load latest" or "keep mine". */
    private function conflict(string $message, array $data): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message, 'errors' => (object) [], 'data' => $data], 409, DeviceApiResponse::headers());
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
                abort(DeviceApiResponse::error(__('invitation_card.closed', [], $language), 409));
            }
        }

        return [$user, $row, $language, $allowed && $row->status === Event::STATUS_ACTIVE];
    }
}
