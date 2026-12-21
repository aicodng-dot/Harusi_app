<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Models\Guest;
use App\Models\NotificationLog;
use App\Services\Invitations\Cards\CardTemplates;
use App\Services\Invitations\InvitationTemplateCatalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Workflow 02 smart guidance: the one recommended next action for an event, decided
 * only from saved data, so the website, the Android app and every reopening agree.
 *
 *   choose_design      new event: no design and no guests yet
 *   create_invitation  guests added, no design chosen yet
 *   continue_editing   a design was chosen (an unfinished Workflow 04 draft) but never saved
 *   add_guests         saved card, no guests yet
 *   send_invitations   saved card and guests, nothing shared yet
 *   continue_sending   sharing started and some earlier guests are still waiting
 *   share_new_guests   everyone shared before was reached; only guests added since remain
 *   manage_event       every guest has been sent their invitation (or the event is closed)
 *
 * "Shared" follows the invitation flow (InvitationProgress): delivered through the
 * WhatsApp API, or confirmed by the customer as sent from their own phone. A saved
 * card is what gets shared, so unsaved editing never blocks sharing.
 */
class EventNextAction
{
    public const ACTIONS = [
        'choose_design', 'create_invitation', 'continue_editing', 'add_guests',
        'send_invitations', 'continue_sending', 'share_new_guests', 'manage_event',
    ];

    /** The activity each action opens. */
    public const ACTIVITY = [
        'choose_design' => 'invitation',
        'create_invitation' => 'invitation',
        'continue_editing' => 'invitation',
        'add_guests' => 'guests',
        'send_invitations' => 'share',
        'continue_sending' => 'share',
        'share_new_guests' => 'share',
        'manage_event' => 'guests',
    ];

    private const DELIVERED = ['sent', 'delivered', 'read'];

    /**
     * @param  object  $event  row with id, invitation_template and status (already authorized)
     * @return array{action: string, activity: string, design_saved: bool,
     *               counts: array{guests: int, shared: int, remaining: int, new_guests: int}}
     */
    public function forEvent(object $event): array
    {
        return $this->forEvents([$event])[(int) $event->id];
    }

    /**
     * One set of grouped reads for a whole list page instead of several per event.
     * With $authorizedIds (a fresh "select e.id" over the customer's authorized
     * events), every event and guest read also carries the membership check in SQL.
     *
     * @param  list<object>  $events
     * @param  (callable(): Builder)|null  $authorizedIds
     * @return array<int, array{action: string, activity: string, design_saved: bool,
     *               counts: array{guests: int, shared: int, remaining: int, new_guests: int}}>
     */
    public function forEvents(array $events, ?callable $authorizedIds = null): array
    {
        if ($events === []) {
            return [];
        }
        $ids = array_values(array_unique(array_map(fn (object $event) => (int) $event->id, $events)));
        $scoped = function (string $table) use ($ids, $authorizedIds): Builder {
            $query = DB::table($table)->useWritePdo()->whereIn('event_id', $ids);

            return $authorizedIds === null ? $query : $query->whereIn('event_id', $authorizedIds());
        };

        $designs = array_flip($scoped('invitation_designs')->distinct()->pluck('event_id')->map(fn ($id) => (int) $id)->all());
        $drafts = array_flip($scoped('invitation_design_drafts')->pluck('event_id')->map(fn ($id) => (int) $id)->all());
        $guestsByEvent = $scoped('guests')->where('status', '!=', Guest::STATUS_CANCELLED)
            ->get(['id', 'event_id', 'created_at'])->groupBy(fn (object $guest) => (int) $guest->event_id);
        $guestIds = $guestsByEvent->flatten(1)->pluck('id')->map(fn ($id) => (int) $id)->all();

        // Guest id => true when reached; event id => most recent reach time.
        $shared = [];
        $lastShared = [];
        if ($guestIds !== []) {
            // Latest WhatsApp API attempt per guest decides its delivery state.
            $latest = $scoped('notification_logs')->where('message_type', NotificationLog::TYPE_DIGITAL_CARD)
                ->whereIn('guest_id', $guestIds)->selectRaw('guest_id, MAX(id) as id')->groupBy('guest_id')->pluck('id');
            foreach (DB::table('notification_logs')->useWritePdo()->whereIn('id', $latest)->get(['guest_id', 'event_id', 'status', 'created_at']) as $log) {
                if (in_array((string) $log->status, self::DELIVERED, true)) {
                    $this->markShared($shared, $lastShared, $log->guest_id, $log->event_id, $log->created_at);
                }
            }
            foreach ($scoped('invitation_shares')->where('status', 'confirmed')->whereIn('guest_id', $guestIds)
                ->get(['guest_id', 'event_id', 'confirmed_at']) as $share) {
                $this->markShared($shared, $lastShared, $share->guest_id, $share->event_id, $share->confirmed_at);
            }
        }

        $result = [];
        foreach ($events as $event) {
            $id = (int) $event->id;
            $result[$id] = $this->decide($event, isset($designs[$id]), isset($drafts[$id]), $guestsByEvent->get($id, collect()), $shared, $lastShared[$id] ?? null);
        }

        return $result;
    }

    private function markShared(array &$shared, array &$lastShared, mixed $guestId, mixed $eventId, mixed $at): void
    {
        $shared[(int) $guestId] = true;
        $lastShared[(int) $eventId] = max($lastShared[(int) $eventId] ?? null, (string) $at);
    }

    private function decide(object $event, bool $designSaved, bool $hasDraft, Collection $guests, array $shared, ?string $lastShared): array
    {
        $templateChosen = $hasDraft || InvitationTemplateCatalog::isValid($event->invitation_template ?? null)
            || CardTemplates::isValid($event->invitation_template ?? null);
        $total = $guests->count();
        $waiting = $guests->reject(fn (object $guest) => isset($shared[(int) $guest->id]));
        $sharedCount = $total - $waiting->count();
        // Guests who joined the list after the most recent confirmed share.
        $newGuests = $lastShared === null ? 0 : $waiting->filter(fn (object $guest) => (string) $guest->created_at > $lastShared)->count();

        $closed = in_array($event->status ?? Event::STATUS_ACTIVE, [Event::STATUS_ARCHIVED, Event::STATUS_CANCELLED], true);
        $action = match (true) {
            $closed => 'manage_event',
            ! $designSaved && ! $templateChosen => $total > 0 ? 'create_invitation' : 'choose_design',
            ! $designSaved => 'continue_editing',
            $total === 0 => 'add_guests',
            $sharedCount === 0 => 'send_invitations',
            $waiting->isEmpty() => 'manage_event',
            $newGuests === $waiting->count() => 'share_new_guests',
            default => 'continue_sending',
        };

        return [
            'action' => $action,
            'activity' => self::ACTIVITY[$action],
            'design_saved' => $designSaved,
            'counts' => [
                'guests' => $total,
                'shared' => $sharedCount,
                'remaining' => $waiting->count(),
                'new_guests' => $newGuests,
            ],
        ];
    }

    /**
     * The website screen for an activity. Invitation Card is one workspace (Workflow 04):
     * it opens the saved design, restores an unfinished draft, or shows the 27 designs.
     */
    public static function activityRoute(string $activity, bool $designSaved): string
    {
        return match ($activity) {
            'invitation' => 'customer.events.card',
            'guests' => 'customer.events.guests',
            default => 'customer.events.share',
        };
    }

    /** Website URL the recommended action opens. */
    public static function url(int $eventId, array $next): string
    {
        $route = self::activityRoute($next['activity'], $next['design_saved']);

        return route($route, ['event' => $eventId]);
    }
}
