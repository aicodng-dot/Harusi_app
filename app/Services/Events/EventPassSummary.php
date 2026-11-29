<?php

namespace App\Services\Events;

use App\Models\Guest;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;

/**
 * Pass and admission summary per event, in one grouped query over `guests`:
 * total invites, expected admissions, checked in, remaining, passes by type
 * (single / double / special-family) and passes by usage (unused, partially
 * used, fully used, cancelled). Cancelled guests count only as "cancelled".
 */
class EventPassSummary
{
    public const EMPTY = [
        'invites' => 0, 'expected' => 0, 'checked_in' => 0, 'remaining' => 0, 'percent' => 0,
        'single' => 0, 'double' => 0, 'special' => 0, 'special_people' => 0,
        'unused' => 0, 'partial' => 0, 'full' => 0, 'cancelled' => 0, 'all' => 0,
    ];

    /**
     * @param  Builder|null  $authorized  optional `select e.id` query that re-applies the caller's
     *                                    membership check inside the guest read (defence in depth)
     * @return array<int, array<string, int>> keyed by event id
     */
    public function forEvents(Connection $connection, array $eventIds, ?Builder $authorized = null): array
    {
        $eventIds = array_values(array_unique(array_map('intval', $eventIds)));
        $out = array_fill_keys($eventIds, self::EMPTY);
        if ($eventIds === []) {
            return $out;
        }
        $c = Guest::STATUS_CANCELLED;
        $rows = $connection->table('guests')->useWritePdo()
            ->whereIn('event_id', $eventIds)
            ->when($authorized, fn (Builder $q) => $q->whereIn('event_id', $authorized))
            ->groupBy('event_id')
            ->selectRaw('event_id, count(*) as all_rows')
            ->selectRaw('sum(case when status <> ? then 1 else 0 end) as invites', [$c])
            ->selectRaw('sum(case when status <> ? then allowed_entries else 0 end) as expected', [$c])
            ->selectRaw('sum(case when status <> ? then used_entries else 0 end) as checked_in', [$c])
            ->selectRaw('sum(case when status <> ? and pass_type = ? then 1 else 0 end) as single_n', [$c, Guest::PASS_SINGLE])
            ->selectRaw('sum(case when status <> ? and pass_type = ? then 1 else 0 end) as double_n', [$c, Guest::PASS_DOUBLE])
            ->selectRaw('sum(case when status <> ? and pass_type = ? then 1 else 0 end) as special_n', [$c, Guest::PASS_SPECIAL])
            ->selectRaw('sum(case when status <> ? and pass_type = ? then allowed_entries else 0 end) as special_people', [$c, Guest::PASS_SPECIAL])
            ->selectRaw('sum(case when status <> ? and used_entries <= 0 then 1 else 0 end) as unused', [$c])
            ->selectRaw('sum(case when status <> ? and used_entries > 0 and used_entries < allowed_entries then 1 else 0 end) as partial_n', [$c])
            ->selectRaw('sum(case when status <> ? and used_entries > 0 and used_entries >= allowed_entries then 1 else 0 end) as full_n', [$c])
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as cancelled', [$c])
            ->get();
        foreach ($rows as $r) {
            $expected = (int) $r->expected;
            $checked = (int) $r->checked_in;
            $out[(int) $r->event_id] = [
                'invites' => (int) $r->invites,
                'expected' => $expected,
                'checked_in' => $checked,
                'remaining' => max(0, $expected - $checked),
                'percent' => $expected === 0 ? 0 : (int) min(100, round($checked * 100 / $expected)),
                'single' => (int) $r->single_n,
                'double' => (int) $r->double_n,
                'special' => (int) $r->special_n,
                'special_people' => (int) $r->special_people,
                'unused' => (int) $r->unused,
                'partial' => (int) $r->partial_n,
                'full' => (int) $r->full_n,
                'cancelled' => (int) $r->cancelled,
                'all' => (int) $r->all_rows,
            ];
        }

        return $out;
    }

    /** @return array<string, int> */
    public function forEvent(Connection $connection, int $eventId): array
    {
        return $this->forEvents($connection, [$eventId])[$eventId];
    }
}
