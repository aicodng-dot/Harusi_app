<?php

namespace App\Services\Events;

use App\Http\Controllers\CustomerHomeController;
use App\Models\Event;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;

/**
 * Workflow 02 My Events list, shared by the website and the Android app: the
 * customer's authorized events with search, All / Upcoming / Past and paging.
 * Authorization stays in SQL (CustomerHomeController::authorizedEvents).
 */
class CustomerEventList
{
    public const FILTERS = ['all', 'upcoming', 'past'];

    public const PER_PAGE = 10;

    public static function filter(mixed $value): string
    {
        return is_string($value) && in_array($value, self::FILTERS, true) ? $value : 'all';
    }

    public static function search(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }
        $value = trim(preg_replace('/[\p{Cc}\s]+/u', ' ', $value) ?? '');

        return mb_substr($value, 0, 100);
    }

    /**
     * @return array{events: LengthAwarePaginator, counts: array<string, int>}
     */
    public function page(Connection $connection, User $user, string $search, string $filter, string $today, int $page = 1, int $perPage = self::PER_PAGE): array
    {
        $base = CustomerHomeController::authorizedEvents($connection, $user);
        $this->applySearch($base, $search);
        $counts = $this->counts(clone $base, $today);

        $list = clone $base;
        $this->applyFilter($list, $filter, $today);
        $events = $list
            // Upcoming (soonest first, undated last), then past (most recent first).
            ->orderByRaw($this->pastSql().' asc', [$today])
            ->orderByRaw('case when e.event_date is null then 1 else 0 end asc')
            ->orderByRaw('case when '.$this->pastSql().' = 0 then e.event_date end asc', [$today])
            ->orderByRaw('case when '.$this->pastSql().' = 1 then e.event_date end desc', [$today])
            ->orderBy('e.id')
            ->select(['e.id', 'e.event_name', 'e.venue_name', 'e.event_date', 'e.event_time', 'e.event_type', 'e.status', 'e.workspace_id', 'e.invitation_template'])
            ->selectSub(fn (Builder $q) => $q->from('guests as g')->whereColumn('g.event_id', 'e.id')->selectRaw('count(*)'), 'guests_count')
            ->paginate($perPage, ['*'], 'page', max(1, $page));

        return ['events' => $events, 'counts' => $counts];
    }

    /** Whether an event counts as past: closed, or its date is before today. */
    public static function isPast(object $event, string $today): bool
    {
        if (in_array($event->status ?? null, [Event::STATUS_ARCHIVED, Event::STATUS_CANCELLED], true)) {
            return true;
        }
        $date = $event->event_date === null ? null : substr((string) $event->event_date, 0, 10);

        return $date !== null && $date < $today;
    }

    private function pastSql(): string
    {
        return "(case when e.status <> 'active' or (e.event_date is not null and date(e.event_date) < ?) then 1 else 0 end)";
    }

    private function applySearch(Builder $query, string $search): void
    {
        if ($search === '') {
            return;
        }
        // "!" as the LIKE escape works on SQLite, MySQL/MariaDB and PostgreSQL alike;
        // a backslash escape is a syntax error on MySQL with its default SQL mode.
        $like = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $query->where(function (Builder $q) use ($like): void {
            foreach (['e.event_name', 'e.venue_name', 'e.bride_name', 'e.groom_name', 'e.event_date'] as $column) {
                $q->orWhereRaw("lower(coalesce({$column}, '')) like ? escape '!'", [$like]);
            }
        });
    }

    private function applyFilter(Builder $query, string $filter, string $today): void
    {
        match ($filter) {
            'upcoming' => $query->where('e.status', Event::STATUS_ACTIVE)
                ->where(fn (Builder $q) => $q->whereNull('e.event_date')->orWhereDate('e.event_date', '>=', $today)),
            'past' => $query->where(fn (Builder $q) => $q->where('e.status', '!=', Event::STATUS_ACTIVE)
                ->orWhereDate('e.event_date', '<', $today)),
            default => null,
        };
    }

    /** @return array{all: int, upcoming: int, past: int} one aggregate query */
    private function counts(Builder $query, string $today): array
    {
        $row = $query->selectRaw(
            'count(*) as c_all, sum(case when '.$this->pastSql().' = 0 then 1 else 0 end) as c_upcoming',
            [$today],
        )->first();
        $all = (int) ($row->c_all ?? 0);
        $upcoming = (int) ($row->c_upcoming ?? 0);

        return ['all' => $all, 'upcoming' => $upcoming, 'past' => $all - $upcoming];
    }
}
