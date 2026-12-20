<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\AuthorizesCustomerEvent;
use App\Http\Controllers\Controller;
use App\Http\Controllers\CustomerHomeController;
use App\Models\Event;
use App\Models\User;
use App\Services\Events\CustomerEventCreation;
use App\Services\Events\CustomerEventForm;
use App\Services\Events\CustomerEventList;
use App\Services\Events\CustomerEventManager;
use App\Services\Events\EventNextAction;
use App\Services\Events\EventSummary;
use App\Services\Invitations\InvitationStudio;
use App\Services\Tenancy\CustomerEventCreationException;
use App\Services\Tenancy\WorkspaceAccess;
use App\Support\DeviceApiResponse;
use App\Support\EventPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Workflow 02 for the Android app: My Events, Create Event, Event Dashboard and
 * event management over the same services, authorization and rules as the website.
 */
class CustomerEventsController extends Controller
{
    use AuthorizesCustomerEvent;

    public function index(Request $request, CustomerEventList $list, EventNextAction $next): JsonResponse
    {
        $user = $this->authorizedCustomer($request);
        $language = $this->language($request, $user);
        $today = Carbon::today()->toDateString();
        $filter = CustomerEventList::filter($request->query('status'));
        $connection = DB::connection();
        ['events' => $events, 'counts' => $counts] = $list->page(
            $connection, $user, CustomerEventList::search($request->query('q')), $filter, $today, max(1, $request->integer('page', 1)),
        );
        $actions = $next->forEvents($events->items(), fn () => CustomerHomeController::authorizedEvents($connection, $user)->select('e.id'));

        return DeviceApiResponse::success('Events.', [
            'events' => array_map(fn (object $event) => $this->card($event, $actions[(int) $event->id], $language, $today), $events->items()),
            'counts' => $counts,
            'filter' => $filter,
            'page' => $events->currentPage(),
            'last_page' => $events->lastPage(),
            'total' => $events->total(),
        ]);
    }

    public function store(Request $request, CustomerEventForm $form, CustomerEventCreation $creation, WorkspaceAccess $access, EventSummary $summary): JsonResponse
    {
        $user = $this->authorizedCustomer($request);
        $language = $this->language($request, $user);
        $key = $request->input('request_key');
        if (! is_string($key) || preg_match(CustomerEventCreation::KEY_PATTERN, $key) !== 1) {
            throw ValidationException::withMessages(['request_key' => 'A request key is required.']);
        }
        [$details, $errors] = $form->validate($request->only(['event_type', 'event_name', 'event_date', 'event_time', 'venue_name']), $language);
        if ($errors !== []) {
            throw ValidationException::withMessages(array_map(fn ($message) => [$message], $errors));
        }

        try {
            $result = $creation->create($user, $key, $details);
        } catch (CustomerEventCreationException $exception) {
            if ($exception->reason() === 'creator_unavailable') {
                return DeviceApiResponse::error('This action is not authorized.', 403);
            }
            report($exception);

            return DeviceApiResponse::error(__('customer_events.form.failed', [], $language), 503);
        }

        $row = $this->authorizedEvent(DB::connection(), $user, (string) $result['event_id'], $access);

        return DeviceApiResponse::success(__('customer_events.list.created', ['name' => $row->event_name], $language), [
            'event' => $this->dashboard($row, $user, $access, $summary, $language),
            'created' => $result['created'],
        ], $result['created'] ? 201 : 200);
    }

    public function show(Request $request, string $event, WorkspaceAccess $access, EventSummary $summary): JsonResponse
    {
        $user = $this->authorizedCustomer($request);
        $row = $this->authorizedEvent(DB::connection(), $user, $event, $access);

        return DeviceApiResponse::success('Event.', ['event' => $this->dashboard($row, $user, $access, $summary, $this->language($request, $user))]);
    }

    public function update(Request $request, string $event, WorkspaceAccess $access, CustomerEventForm $form, CustomerEventManager $events, InvitationStudio $studio, EventSummary $summary): JsonResponse
    {
        $user = $this->authorizedCustomer($request);
        $language = $this->language($request, $user);
        $row = $this->permitted($user, $event, $access, 'event.update');
        if ($row->status !== Event::STATUS_ACTIVE) {
            return DeviceApiResponse::error(__('customer_events.form.closed', [], $language), 409);
        }
        [$details, $errors] = $form->validate($request->only(['event_type', 'event_name', 'event_date', 'event_time', 'venue_name']), $language, $row);
        if ($errors !== []) {
            throw ValidationException::withMessages(array_map(fn ($message) => [$message], $errors));
        }
        $events->update((int) $row->id, $details);
        $studio->activity((int) $row->id, (int) $user->getKey(), 'event_updated');
        $fresh = $this->authorizedEvent(DB::connection(), $user, (string) $row->id, $access);

        return DeviceApiResponse::success(__('customer_events.form.saved', [], $language), ['event' => $this->dashboard($fresh, $user, $access, $summary, $language)]);
    }

    public function destroy(Request $request, string $event, WorkspaceAccess $access, CustomerEventManager $events): JsonResponse
    {
        $user = $this->authorizedCustomer($request);
        $language = $this->language($request, $user);
        $row = $this->permitted($user, $event, $access, 'event.delete');
        $typed = is_string($request->input('confirm_name')) ? trim($request->input('confirm_name')) : '';
        if ($typed === '' || mb_strtolower($typed) !== mb_strtolower(trim((string) $row->event_name))) {
            throw ValidationException::withMessages(['confirm_name' => [__('customer_manage.event.confirm_mismatch', [], $language)]]);
        }
        $blocked = $events->delete((int) $row->id);
        if ($blocked !== null) {
            return DeviceApiResponse::error(__('customer_manage.event.blocked.'.$blocked, [], $language), 409);
        }

        return DeviceApiResponse::success(__('customer_events.list.deleted', ['name' => $row->event_name], $language), []);
    }

    private function permitted(User $user, string $event, WorkspaceAccess $access, string $permission): object
    {
        $connection = DB::connection();
        $row = $this->authorizedEvent($connection, $user, $event, $access);
        abort_unless($access->allows($connection, (int) $user->getKey(), (int) $row->workspace_id, $permission, (int) $row->id), 404);

        return $row;
    }

    /** One My Events card. */
    private function card(object $event, array $next, string $language, string $today): array
    {
        $closed = $event->status !== Event::STATUS_ACTIVE;
        $progress = $closed ? 'closed' : $next['action'];

        return [
            'id' => (int) $event->id,
            'name' => (string) $event->event_name,
            'type' => $event->event_type,
            'type_label' => EventPresenter::typeLabel($event->event_type, $language),
            'date' => EventPresenter::isoDate($event->event_date),
            'date_label' => EventPresenter::date($event->event_date, $language),
            'time' => EventPresenter::time($event->event_time),
            'venue' => $event->venue_name,
            'status' => (string) $event->status,
            'past' => CustomerEventList::isPast($event, $today),
            'progress' => ['key' => $progress, 'label' => __('customer_events.progress.'.$progress, [], $language)],
        ];
    }

    /** The dashboard: details, figures, the recommended action and the activity links. */
    private function dashboard(object $row, User $user, WorkspaceAccess $access, EventSummary $summary, string $language): array
    {
        $today = Carbon::today()->toDateString();
        ['next' => $next, 'stats' => $stats] = $summary->forEvent($row);
        $closed = $row->status !== Event::STATUS_ACTIVE;
        $key = $closed ? 'closed' : $next['action'];
        $count = match ($key) {
            'continue_sending' => $next['counts']['remaining'],
            'share_new_guests' => $next['counts']['new_guests'],
            default => $next['counts']['guests'],
        };
        $id = (int) $row->id;
        $connection = DB::connection();
        $userId = (int) $user->getKey();

        return $this->card($row, $next, $language, $today) + [
            'stats' => $stats,
            'next' => [
                'action' => $key,
                'activity' => $next['activity'],
                'title' => __('customer_events.next.'.$key.'.title', [], $language),
                'body' => trans_choice('customer_events.next.'.$key.'.body', max(1, $count), ['count' => number_format($count)], $language),
                'button' => __('customer_events.next.'.$key.'.action', [], $language),
                'url' => EventNextAction::url($id, $next),
            ],
            'can_edit' => ! $closed && $access->allows($connection, $userId, (int) $row->workspace_id, 'event.update', $id),
            'can_delete' => $access->allows($connection, $userId, (int) $row->workspace_id, 'event.delete', $id),
            // Invitation Card, Guests and Share open the existing website screens until their app workflows ship.
            'links' => [
                'invitation' => route(EventNextAction::activityRoute('invitation', $next['design_saved']), ['event' => $id]),
                'guests' => route('customer.events.guests', ['event' => $id]),
                'share' => route('customer.events.share', ['event' => $id]),
                'rsvp' => route('customer.events.rsvp', ['event' => $id]),
                'history' => route('customer.events.share.history', ['event' => $id]),
            ],
        ];
    }

    private function language(Request $request, User $user): string
    {
        $language = $request->input('language', $request->header('X-App-Language', $user->preferred_language));

        return in_array($language, User::SUPPORTED_LANGUAGES, true) ? $language : 'sw';
    }
}
