<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Events\CustomerEventCreation;
use App\Services\Events\CustomerEventForm;
use App\Services\Tenancy\CustomerEventCreationException;
use App\Support\EventTypes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Workflow 02 "New Event": one short form (type, name, date, time, location).
 * A first-time customer's personal workspace is created with the event, and the
 * new event's dashboard opens. A one-time request key makes repeated or concurrent
 * submissions resolve to the same event.
 */
class CustomerEventCreateController extends Controller
{
    private const LAST_KEY = 'customer_event_last';

    public function create(Request $request, CustomerEventCreation $creation): Response
    {
        $user = $this->customer($request);
        $type = EventTypes::isCreatable($request->query('type')) ? $request->query('type') : '';

        return $this->form($request, $user, $creation, [
            'event_type' => $type, 'event_name' => '', 'event_date' => '', 'event_time' => '', 'venue_name' => '',
        ], (string) Str::uuid());
    }

    public function store(Request $request, CustomerEventForm $form, CustomerEventCreation $creation): Response|RedirectResponse
    {
        $user = $this->customer($request);
        $language = CustomerHomeController::language($request, $user);
        $key = $request->input('request_key');

        // A repeated tap after success opens the same event.
        $last = $request->session()->get(self::LAST_KEY);
        if (is_string($key) && is_array($last) && ($last['user_id'] ?? null) === (int) $user->getKey()
            && hash_equals((string) ($last['request_key'] ?? ''), $key) && (int) ($last['event_id'] ?? 0) > 0) {
            return $this->opened((int) $last['event_id']);
        }
        if (! is_string($key) || preg_match(CustomerEventCreation::KEY_PATTERN, $key) !== 1) {
            $key = (string) Str::uuid();
        }

        [$details, $errors, $values] = $form->validate($request->only(['event_type', 'event_name', 'event_date', 'event_time', 'venue_name']), $language);
        if ($errors !== []) {
            return $this->form($request, $user, $creation, $values, $key, $errors, 422);
        }

        $workspace = $request->input('workspace_id');
        $workspaceId = is_string($workspace) && preg_match('/\A[1-9][0-9]{0,18}\z/', $workspace) === 1 ? (int) $workspace : null;
        try {
            $result = $creation->create($user, $key, $details, $workspaceId);
        } catch (CustomerEventCreationException $exception) {
            abort_if($exception->reason() === 'creator_unavailable', 403);
            if ($exception->reason() !== 'workspace_unavailable') {
                report($exception);
            }

            return $this->form($request, $user, $creation, $values, $key, ['form' => __('customer_events.form.failed', [], $language)], 503);
        }

        $request->session()->put(self::LAST_KEY, [
            'user_id' => (int) $user->getKey(), 'request_key' => $key, 'event_id' => $result['event_id'],
        ]);

        return $this->opened($result['event_id'])->with('customer_event_created', $details['event_name']);
    }

    /** Earlier two-step flow (choose type, then details): both now lead to the one form. */
    public function legacyType(Request $request): RedirectResponse
    {
        $this->customer($request);
        $type = $request->input('event_type');

        return redirect()->route('customer.events.create', EventTypes::isCreatable($type) ? ['type' => $type] : []);
    }

    public function legacyDetails(Request $request): RedirectResponse
    {
        $this->customer($request);

        return redirect()->route('customer.events.create');
    }

    private function opened(int $eventId): RedirectResponse
    {
        return redirect()->route('customer.events.dashboard', ['event' => $eventId])->withHeaders($this->privateHeaders());
    }

    private function form(Request $request, User $user, CustomerEventCreation $creation, array $values, string $key, array $errors = [], int $status = 200): Response
    {
        $workspaces = $creation->eligibleWorkspaces(DB::connection(), $user);

        return response()->view('customer.event_form', [
            'language' => CustomerHomeController::language($request, $user),
            'mode' => 'create',
            'event' => null,
            'values' => $values,
            'formErrors' => $errors,
            'requestKey' => $key,
            'workspaces' => $workspaces->count() > 1 ? $workspaces : collect(),
            'selectedWorkspace' => $request->input('workspace_id'),
            'minDate' => Carbon::today(config('app.timezone'))->toDateString(),
            'readOnly' => false,
            'canDelete' => false,
            'deleteBlocker' => null,
        ], $status)->withHeaders($this->privateHeaders());
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->hasSafeIdentityId() && $user->isCustomer() && $user->canAuthenticate(), 403);

        return $user;
    }

    private function privateHeaders(): array
    {
        return ['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer'];
    }
}
