<?php

namespace App\Services\Events;

use App\Exceptions\OfflineEventLockedException;
use App\Models\Guest;
use App\Services\Invitations\InvitationStudio;
use App\Services\Rsvp\RsvpService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Workflow 03 Independent Guest Management, shared by the website and the Android app:
 * the guest list (search, pass filters, paging), guest details and the add / edit /
 * remove actions. Validation, duplicate checks, credentials and admission rules stay in
 * CustomerGuests; this class only shapes them for both platforms. The caller authorizes
 * the account and the event (and `event.update` for writes) before calling.
 *
 * Nothing here needs an invitation design: guests can be managed at any time.
 */
class GuestBook
{
    public const FILTERS = ['all', Guest::PASS_SINGLE, Guest::PASS_DOUBLE, Guest::PASS_SPECIAL];

    public const PER_PAGE = 20;

    /** A repeated Add Guest submission with the same key returns the first result for this long. */
    private const REPLAY_SECONDS = 86400;

    public function __construct(
        private readonly CustomerGuests $guests,
        private readonly EventPassSummary $passes,
        private readonly InvitationStudio $studio,
        private readonly RsvpService $rsvp,
    ) {}

    public static function filter(mixed $value): string
    {
        return is_string($value) && in_array($value, self::FILTERS, true) ? $value : 'all';
    }

    public static function search(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        return mb_substr(trim((string) preg_replace('/[\p{Cc}\s]+/u', ' ', $value)), 0, 60);
    }

    /**
     * One page of the event's guests, alphabetical like a phone's contacts.
     * Search matches part of the name, the phone digits (0712…, 255712…, +255 712…)
     * or the manual code. Cancelled guests stay listed (and marked) so nothing vanishes.
     */
    public function page(int $eventId, string $search, string $filter, int $page = 1, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        $query = DB::table('guests as g')->useWritePdo()->where('g.event_id', $eventId);
        if ($filter !== 'all') {
            $query->where('g.pass_type', $filter);
        }
        $this->applySearch($query, $search);

        return $query->orderByRaw('lower(g.name) asc')->orderBy('g.id')
            ->select(['g.id', 'g.name', 'g.phone_number', 'g.pass_type', 'g.allowed_entries', 'g.used_entries', 'g.status'])
            ->paginate($perPage, ['*'], 'page', max(1, $page));
    }

    /** Totals and the compact pass summary (EventPassSummary: cancelled guests excluded). */
    public function summary(int $eventId): array
    {
        $s = $this->passes->forEvent(DB::connection(), $eventId);

        return [
            'guests' => $s['invites'], 'expected' => $s['expected'],
            'single' => $s['single'], 'double' => $s['double'], 'special' => $s['special'], 'special_people' => $s['special_people'],
            'checked_in' => $s['checked_in'], 'remaining' => $s['remaining'],
            'unused' => $s['unused'], 'partial' => $s['partial'], 'full' => $s['full'], 'cancelled' => $s['cancelled'],
        ];
    }

    private function applySearch(Builder $query, string $search): void
    {
        if ($search === '') {
            return;
        }
        $like = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $digits = (string) preg_replace('/\D+/', '', $search);
        // 0712 345 678 and 255 712 345 678 both match the stored +255712345678.
        $local = str_starts_with($digits, '255') ? substr($digits, 3) : ltrim($digits, '0');
        $query->where(function (Builder $w) use ($like, $local, $search): void {
            $w->whereRaw("lower(g.name) like ? escape '!'", [$like]);
            if (strlen($local) >= 3) {
                $w->orWhereRaw("g.phone_number like ? escape '!'", ['%'.$local.'%']);
            }
            if (preg_match('/\A[A-Za-z0-9-]{4,20}\z/', $search) === 1) {
                $w->orWhereRaw('upper(g.manual_code) = ?', [strtoupper($search)]);
            }
        });
    }

    /** One list row, the same on both platforms. */
    public static function row(object $guest, string $language): array
    {
        $phone = (string) ($guest->phone_number ?? '');
        $allowed = (int) $guest->allowed_entries;
        $used = (int) $guest->used_entries;

        return [
            'id' => (int) $guest->id,
            'name' => (string) $guest->name,
            'initials' => self::initials((string) $guest->name),
            'phone' => $phone === '' ? null : $phone,
            'phone_display' => $phone === '' ? null : self::formatPhone($phone),
            'phone_masked' => $phone === '' ? null : self::maskPhone($phone),
            'pass_type' => (string) $guest->pass_type,
            'pass_label' => __('guest_book.passes.'.$guest->pass_type, [], $language),
            'allowed_entries' => $allowed,
            'entries_label' => trans_choice('guest_book.entries', $allowed, ['count' => $allowed], $language),
            'used_entries' => $used,
            'remaining_entries' => max(0, $allowed - $used),
            'status' => (string) $guest->status,
            'cancelled' => $guest->status === Guest::STATUS_CANCELLED,
        ];
    }

    /**
     * Guest details: the list row plus the existing manual code, QR state, admission
     * history and RSVP reply. Read only; nothing is issued or rotated here.
     */
    public function details(int $eventId, int $guestId, string $language): ?array
    {
        $guest = DB::table('guests')->useWritePdo()->where('event_id', $eventId)->where('id', $guestId)
            ->first(['id', 'name', 'phone_number', 'pass_type', 'allowed_entries', 'used_entries', 'status', 'manual_code', 'created_at']);
        if ($guest === null) {
            return null;
        }
        $qr = DB::table('qr_codes')->where('guest_id', $guestId)->orderByDesc('id')->first(['is_active', 'revoked_at']);
        $admissions = DB::table('admissions')->where('guest_id', $guestId)->orderByDesc('admitted_at')->limit(10)->get(['quantity', 'admitted_at']);
        $checkins = DB::table('checkins')->where('guest_id', $guestId)->where('scan_result', 'admitted')->orderByDesc('checked_in_at')->limit(10)->get(['entries_added', 'checked_in_at', 'gate_name']);
        $history = $admissions->map(fn ($a) => ['entries' => (int) $a->quantity, 'at' => (string) $a->admitted_at, 'gate' => null])
            ->concat($checkins->map(fn ($c) => ['entries' => (int) $c->entries_added, 'at' => (string) $c->checked_in_at, 'gate' => $c->gate_name]))
            ->sortByDesc('at')->take(10)->values()
            ->map(fn ($h) => $h + [
                'at_label' => self::moment($h['at'], $language),
                'entries_label' => trans_choice('guest_book.details.history_entries', $h['entries'], ['count' => $h['entries']], $language),
            ])->all();
        $everAdmitted = (int) $guest->used_entries > 0 || $admissions->isNotEmpty() || $checkins->isNotEmpty();

        $rsvp = null;
        $settings = $this->rsvp->settings($eventId);
        $reply = $this->rsvp->forGuest($eventId, $guestId);
        if ($settings['enabled'] && $reply !== null) {
            $rsvp = [
                'response' => (string) $reply->response,
                'label' => __('rsvp.responses.'.$reply->response, [], $language),
                'attending_count' => $reply->attending_count === null ? null : (int) $reply->attending_count,
                'responded_at' => $reply->responded_at === null ? null : self::moment((string) $reply->responded_at, $language),
                'note' => $reply->note === null || $reply->note === '' ? null : (string) $reply->note,
            ];
        }

        return self::row($guest, $language) + [
            'manual_code' => (string) $guest->manual_code,
            'qr_active' => $qr !== null && (bool) $qr->is_active && $qr->revoked_at === null,
            'admission' => [
                'used' => (int) $guest->used_entries,
                'remaining' => max(0, (int) $guest->allowed_entries - (int) $guest->used_entries),
                'history' => $history,
            ],
            'rsvp' => $rsvp,
            'rsvp_enabled' => $settings['enabled'],
            'removable' => ! $everAdmitted,
            'added_label' => self::moment((string) $guest->created_at, $language),
        ];
    }

    /**
     * Add one guest (website form and app). Returns:
     *   saved      ['guest' => Guest]
     *   invalid    ['errors' => field keys]
     *   duplicate  ['duplicate' => 'phone'|'name'] (the customer may confirm "Save anyway")
     *   locked     an offline scanner holds the event
     * A repeated request key (double tap, retry after a lost answer) returns the first
     * saved guest instead of adding the same person twice.
     *
     * @return array{status: string, guest?: Guest, errors?: list<string>, duplicate?: string, replayed?: bool}
     */
    public function add(int $eventId, int $userId, array $input, bool $allowDuplicate, ?string $requestKey = null): array
    {
        $replayKey = $requestKey !== null && preg_match('/\A[A-Za-z0-9-]{16,64}\z/', $requestKey) === 1
            ? 'guest-add:'.$userId.':'.$eventId.':'.$requestKey : null;
        $earlier = fn (): ?Guest => $replayKey === null || ($id = Cache::get($replayKey)) === null ? null
            : Guest::query()->useWritePdo()->where('event_id', $eventId)->whereKey((int) $id)->first();
        if (($guest = $earlier()) !== null) {
            return ['status' => 'saved', 'guest' => $guest, 'replayed' => true];
        }
        [$payload, $errors] = $this->guests->validate($input);
        if ($payload === null) {
            return ['status' => 'invalid', 'errors' => $errors];
        }
        try {
            $result = DB::transaction(function () use ($eventId, $payload, $allowDuplicate, $earlier, $replayKey): array {
                // Locked first so two quick submissions cannot both pass the checks below.
                DB::table('events')->useWritePdo()->where('id', $eventId)->lockForUpdate()->first(['id']);
                if (($guest = $earlier()) !== null) {
                    return [$guest, true];
                }
                $duplicate = $this->guests->duplicates($eventId, [$payload])[0] ?? null;
                if ($duplicate !== null && ! $allowDuplicate) {
                    return [$duplicate, false];
                }
                $guest = $this->guests->create($eventId, [$payload])[0];
                if ($replayKey !== null) {
                    Cache::put($replayKey, (int) $guest->id, self::REPLAY_SECONDS);
                }

                return [$guest, false];
            });
        } catch (OfflineEventLockedException) {
            return ['status' => 'locked'];
        }
        [$guest, $replayed] = $result;
        if (is_string($guest)) {
            return ['status' => 'duplicate', 'duplicate' => $guest];
        }
        if ($replayed) {
            return ['status' => 'saved', 'guest' => $guest, 'replayed' => true];
        }
        $this->studio->activity($eventId, $userId, 'guest_added', (int) $guest->id);

        return ['status' => 'saved', 'guest' => $guest];
    }

    /**
     * Edit one guest. The QR credential, manual code and admission counters are kept;
     * the allowance can never drop below entries already used.
     *
     * @return array{status: string, errors?: list<string>, duplicate?: string, guest?: Guest}
     */
    public function update(int $eventId, int $userId, int $guestId, array $input, bool $allowDuplicate): array
    {
        [$payload, $errors] = $this->guests->validate($input);
        if ($payload === null) {
            return ['status' => 'invalid', 'errors' => $errors];
        }
        // Only a changed name or phone can make a new possible duplicate: changing the pass
        // does not ask again about a shared phone the customer already accepted.
        $current = DB::table('guests')->useWritePdo()->where('event_id', $eventId)->where('id', $guestId)->first(['name', 'phone_number']);
        $identityChanged = $current === null
            || mb_strtolower(trim((string) $current->name)) !== mb_strtolower(trim((string) $payload['name']))
            || (string) $current->phone_number !== (string) $payload['phone_number'];
        $duplicate = $identityChanged ? $this->guests->duplicateOfOther($eventId, $guestId, $payload) : null;
        if ($duplicate !== null && ! $allowDuplicate) {
            return ['status' => 'duplicate', 'duplicate' => $duplicate];
        }
        try {
            $refused = $this->guests->update($eventId, $guestId, $payload);
        } catch (OfflineEventLockedException) {
            return ['status' => 'locked'];
        }
        if ($refused === 'used') {
            return ['status' => 'invalid', 'errors' => ['allowed_below_used']];
        }
        $this->studio->activity($eventId, $userId, 'guest_updated', $guestId);

        return ['status' => 'saved', 'guest' => Guest::query()->useWritePdo()->findOrFail($guestId)];
    }

    /**
     * Remove a guest who was never admitted (existing rule). Admitted guests keep their
     * record and scan history.
     *
     * @return 'removed'|'admitted'|'locked'
     */
    public function remove(int $eventId, int $userId, int $guestId): string
    {
        try {
            $refused = $this->guests->delete($eventId, $guestId);
        } catch (OfflineEventLockedException) {
            return 'locked';
        }
        if ($refused === 'admitted') {
            return 'admitted';
        }
        $this->studio->activity($eventId, $userId, 'guest_deleted', null, ['guest' => $guestId]);

        return 'removed';
    }

    public static function initials(string $name): string
    {
        $words = array_values(array_filter(preg_split('/[\s&,]+/u', trim($name)) ?: [], fn ($w) => preg_match('/\p{L}/u', $w) === 1));
        if ($words === []) {
            return '?';
        }
        $first = mb_strtoupper(mb_substr($words[0], 0, 1));

        return count($words) > 1 ? $first.mb_strtoupper(mb_substr($words[count($words) - 1], 0, 1)) : $first;
    }

    /** +255712345678 → +255 712 345 678 */
    public static function formatPhone(string $phone): string
    {
        return preg_match('/\A\+255(\d{3})(\d{3})(\d{3})\z/', $phone, $m) === 1 ? "+255 {$m[1]} {$m[2]} {$m[3]}" : $phone;
    }

    /** +255712345678 → +255 712 *** 678 (lists only; details and edit show the full number). */
    public static function maskPhone(string $phone): string
    {
        return preg_match('/\A\+255(\d{3})\d{3}(\d{3})\z/', $phone, $m) === 1 ? "+255 {$m[1]} *** {$m[2]}" : '***';
    }

    private static function moment(?string $value, string $language): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $at = Carbon::parse($value, 'UTC')->setTimezone(RsvpService::TIMEZONE)->locale($language);

        return $at->translatedFormat('j M Y, H:i');
    }
}
