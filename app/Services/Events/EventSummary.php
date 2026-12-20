<?php

namespace App\Services\Events;

use App\Models\Guest;
use Illuminate\Support\Facades\DB;

/**
 * Workflow 02 dashboard figures for one authorized event, shared by the website and
 * the Android app so both show the same numbers and the same next action:
 *   guests            non-cancelled guests
 *   expected_entries  admission entries those guests may use (sum of allowed_entries)
 *   shared            guests whose invitation was delivered or confirmed as sent
 */
class EventSummary
{
    public function __construct(private readonly EventNextAction $next) {}

    /** @return array{next: array, stats: array{guests: int, expected_entries: int, shared: int}} */
    public function forEvent(object $event): array
    {
        $next = $this->next->forEvent($event);
        $entries = (int) DB::table('guests')->useWritePdo()->where('event_id', (int) $event->id)
            ->where('status', '!=', Guest::STATUS_CANCELLED)->sum('allowed_entries');

        return [
            'next' => $next,
            'stats' => [
                'guests' => $next['counts']['guests'],
                'expected_entries' => $entries,
                'shared' => $next['counts']['shared'],
            ],
        ];
    }
}
