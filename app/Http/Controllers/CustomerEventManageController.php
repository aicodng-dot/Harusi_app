<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesCustomerEvent;
use App\Models\Event;
use App\Models\User;
use App\Services\Events\CustomerEventForm;
use App\Services\Events\CustomerEventManager;
use App\Services\Invitations\InvitationStudio;
use App\Services\Tenancy\WorkspaceAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Edit Event / Delete Event for the event's workspace owner or manager.
 * Editing needs WorkspaceAccess `event.update`; deleting needs `event.delete` (owner only)
 * plus the typed event name, and is refused once the event has been used for admission.
 */
class CustomerEventManageController extends Controller
{
    use AuthorizesCustomerEvent;

    public function __construct(private readonly CustomerEventManager $events) {}

    public function edit(Request $request, string $event, WorkspaceAccess $access): Response
    {
        [$user, $row, $language] = $this->context($request, $event, $access, 'event.update');

        return $this->form($row, $language, $this->values($row), [], $this->canDelete($user, $row, $access));
    }

    public function update(Request $request, string $event, WorkspaceAccess $access, InvitationStudio $studio, CustomerEventForm $form): Response|RedirectResponse
    {
        [$user, $row, $language] = $this->context($request, $event, $access, 'event.update');
        abort_unless($row->status === Event::STATUS_ACTIVE, 409);
        [$details, $errors, $values] = $form->validate(
            $request->only(['event_type', 'event_name', 'event_date', 'event_time', 'venue_name']) + ['support_phone' => $request->input('support_phone', '')],
            $language,
            $row,
        );
        if ($errors !== []) {
            return $this->form($row, $language, $values, $errors, $this->canDelete($user, $row, $access), 422);
        }
        $this->events->update((int) $row->id, $details);
        $studio->activity((int) $row->id, (int) $user->getKey(), 'event_updated');

        return redirect()->route('customer.events.dashboard', ['event' => $row->id])
            ->with('customer_event_notice', __('customer_events.form.saved', [], $language));
    }

    public function destroy(Request $request, string $event, WorkspaceAccess $access): Response|RedirectResponse
    {
        [$user, $row, $language] = $this->context($request, $event, $access, 'event.delete');
        $typed = is_string($request->input('confirm_name')) ? trim($request->input('confirm_name')) : '';
        if ($typed === '' || mb_strtolower($typed) !== mb_strtolower(trim((string) $row->event_name))) {
            return $this->form($row, $language, $this->values($row), ['confirm_name' => __('customer_manage.event.confirm_mismatch', [], $language)], true, 422);
        }
        $blocked = $this->events->delete((int) $row->id);
        if ($blocked !== null) {
            return $this->form($row, $language, $this->values($row), ['delete' => __('customer_manage.event.blocked.'.$blocked, [], $language)], true, 409);
        }

        return redirect()->route('customer.home')
            ->with('customer_event_deleted', __('customer_events.list.deleted', ['name' => $row->event_name], $language));
    }

    /** @return array{0: User, 1: object, 2: string} */
    private function context(Request $request, string $event, WorkspaceAccess $access, string $permission): array
    {
        $user = $this->authorizedCustomer($request);
        $connection = DB::connection();
        $row = $this->authorizedEvent($connection, $user, $event, $access);
        abort_unless($access->allows($connection, (int) $user->getKey(), (int) $row->workspace_id, $permission, (int) $row->id), 404);

        return [$user, $row, CustomerHomeController::language($request, $user)];
    }

    private function canDelete(User $user, object $row, WorkspaceAccess $access): bool
    {
        return $access->allows(DB::connection(), (int) $user->getKey(), (int) $row->workspace_id, 'event.delete', (int) $row->id);
    }

    private function values(object $row): array
    {
        return [
            'event_type' => (string) ($row->event_type ?? ''),
            'event_name' => (string) $row->event_name,
            'event_date' => $row->event_date ? Carbon::parse($row->event_date)->format('Y-m-d') : '',
            'event_time' => $row->event_time ? substr((string) $row->event_time, 0, 5) : '',
            'venue_name' => (string) ($row->venue_name ?? ''),
            // Not part of the shared authorized-event select, so read it here; otherwise the
            // form would show it empty and saving would clear the organizer's number.
            'support_phone' => (string) (DB::table('events')->where('id', $row->id)->value('support_phone') ?? ''),
        ];
    }

    private function form(object $row, string $language, array $values, array $errors, bool $canDelete, int $status = 200): Response
    {
        return response()->view('customer.event_form', [
            'language' => $language,
            'mode' => 'edit',
            'event' => $row,
            'values' => $values,
            'formErrors' => $errors,
            'requestKey' => null,
            'workspaces' => collect(),
            'selectedWorkspace' => null,
            'minDate' => Carbon::today(config('app.timezone'))->toDateString(),
            'readOnly' => $row->status !== Event::STATUS_ACTIVE,
            'canDelete' => $canDelete,
            'deleteBlocker' => $canDelete ? $this->events->deletionBlocker((int) $row->id) : null,
        ], $status)->withHeaders($this->privateEventHeaders());
    }
}
