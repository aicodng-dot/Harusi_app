<?php

namespace App\Services\Events;

use App\Exceptions\OfflineEventLockedException;
use App\Services\Invitations\InvitationStudio;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Workflow 03 Import Guests, shared by the website and the Android app: an Excel/CSV
 * file or a pasted list is checked, shown as a short preview, and the valid rows are
 * imported only when the customer confirms. Rows with problems never block the valid
 * ones; the preview says which rows were accepted and why others were not.
 *
 * Row outcomes:
 *   ready     valid and new: imported
 *   possible  valid, but shares a phone number or a name with a guest already in the
 *             event or earlier in the list. Not assumed to be a duplicate (families share
 *             phones): skipped unless the customer chooses to import these too
 *   exists    same name and phone as a guest already in the event: never imported again,
 *             so importing the same file twice cannot double the list
 *   repeat    same name and phone as an earlier row of the same list: skipped
 *   invalid   with the failing fields
 *
 * The checked rows wait in the cache under a one-time token for this customer and event;
 * confirming takes them exactly once and re-checks "exists" inside a locked transaction.
 */
class GuestImport
{
    public const MAX_FILE_BYTES = 2 * 1024 * 1024;

    private const TTL_SECONDS = 1800;

    public function __construct(
        private readonly CustomerGuests $guests,
        private readonly InvitationStudio $studio,
    ) {}

    /**
     * @return array{error: ?string, rows: list<array{row: int, data: array}>}
     *                                                                          error: missing, type, size, unreadable, columns, empty, too_many
     */
    public function readFile(mixed $file): array
    {
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            return ['error' => 'missing', 'rows' => []];
        }
        if (! in_array(strtolower($file->getClientOriginalExtension()), ['xlsx', 'csv'], true)) {
            return ['error' => 'type', 'rows' => []];
        }
        if ($file->getSize() > self::MAX_FILE_BYTES) {
            return ['error' => 'size', 'rows' => []];
        }
        $read = $this->guests->read($file);

        return ['error' => $read['error'], 'rows' => $read['rows']];
    }

    /** @return array{error: ?string, rows: list<array{row: int, data: array}>} error: empty, too_long */
    public function readText(mixed $text): array
    {
        $text = is_string($text) ? $text : '';
        if (mb_strlen($text) > GuestTextParser::MAX_TEXT) {
            return ['error' => 'too_long', 'rows' => []];
        }
        $parsed = GuestTextParser::structured($text);
        if ($parsed['rows'] === []) {
            return ['error' => 'empty', 'rows' => []];
        }
        if ($parsed['truncated']) {
            return ['error' => 'too_many', 'rows' => []];
        }
        $rows = [];
        foreach ($parsed['rows'] as $index => $data) {
            $rows[] = ['row' => $index + 1, 'data' => $data, 'pasted' => true];
        }

        return ['error' => null, 'rows' => $rows];
    }

    /**
     * Checks the rows and keeps the importable ones under a new token.
     *
     * @param  list<array{row: int, data: array, pasted?: bool}>  $rows
     * @return array{token: ?string, counts: array{rows: int, ready: int, possible: int, skipped: int, invalid: int}, rows: list<array>}
     */
    public function preview(int $eventId, int $userId, array $rows, string $source, string $label): array
    {
        [$existingPairs, $existingPhones, $existingNames] = $this->existing($eventId);
        $seenPairs = [];
        $seenPhones = [];
        $seenNames = [];
        $out = [];
        $ready = [];
        $possible = [];
        foreach ($rows as $row) {
            $pasted = (bool) ($row['pasted'] ?? false);
            // Pasted lists are read leniently (as the Add Guests page always did); files strictly.
            $data = $pasted ? GuestTextParser::normalise($row['data']) : CustomerGuests::defaultPass($row['data']);
            [$payload, $errors] = $this->guests->validate($data, ! $pasted);
            $item = [
                'row' => (int) $row['row'],
                'name' => mb_substr((string) ($row['data']['name'] ?? ''), 0, 120),
                'phone' => mb_substr((string) ($row['data']['phone_number'] ?? ''), 0, 40),
                'pass_type' => $payload['pass_type'] ?? null,
                'allowed_entries' => $payload['allowed_entries'] ?? null,
                'status' => 'ready',
                'reason' => null,
                'errors' => $errors,
            ];
            if ($payload === null) {
                $item['status'] = 'invalid';
                $item['reason'] = $errors[0] ?? 'name';
            } else {
                $name = self::nameKey($payload['name']);
                $pair = $name."\0".$payload['phone_number'];
                $phone = $payload['phone_number'];
                if (isset($existingPairs[$pair])) {
                    $item['status'] = 'exists';
                } elseif (isset($seenPairs[$pair])) {
                    $item['status'] = 'repeat';
                } elseif ($phone !== '' && isset($existingPhones[$phone])) {
                    [$item['status'], $item['reason']] = ['possible', 'phone'];
                } elseif (isset($existingNames[$name])) {
                    [$item['status'], $item['reason']] = ['possible', 'name'];
                } elseif ($phone !== '' && isset($seenPhones[$phone])) {
                    [$item['status'], $item['reason']] = ['possible', 'list_phone'];
                } elseif (isset($seenNames[$name])) {
                    [$item['status'], $item['reason']] = ['possible', 'list_name'];
                }
                if ($item['status'] === 'ready') {
                    $ready[] = $payload;
                } elseif ($item['status'] === 'possible') {
                    $possible[] = $payload;
                }
                if (in_array($item['status'], ['ready', 'possible'], true)) {
                    $seenPairs[$pair] = true;
                    $seenNames[$name] = true;
                    if ($phone !== '') {
                        $seenPhones[$phone] = true;
                    }
                }
            }
            $out[] = $item;
        }
        $statuses = array_count_values(array_column($out, 'status'));
        $token = null;
        if ($ready !== [] || $possible !== []) {
            $token = Str::random(40);
            Cache::put($this->key($userId, $eventId, $token), [
                'ready' => $ready, 'possible' => $possible, 'source' => $source,
                // Invalid, already added and repeated rows: never imported, counted in the result.
                'other' => count($out) - count($ready) - count($possible),
            ], self::TTL_SECONDS);
        }

        return [
            'token' => $token,
            'source' => $source,
            'label' => mb_substr($label, 0, 80),
            'counts' => [
                'rows' => count($out),
                'ready' => $statuses['ready'] ?? 0,
                'possible' => $statuses['possible'] ?? 0,
                'skipped' => ($statuses['exists'] ?? 0) + ($statuses['repeat'] ?? 0),
                'invalid' => $statuses['invalid'] ?? 0,
            ],
            'rows' => $out,
        ];
    }

    /**
     * Imports the checked rows of one preview, once.
     *
     * @return array{status: 'imported'|'expired'|'locked', created?: int, skipped?: int, ids?: list<int>}
     */
    public function confirm(int $eventId, int $userId, mixed $token, bool $includePossible): array
    {
        if (! is_string($token) || preg_match('/\A[A-Za-z0-9]{40}\z/', $token) !== 1) {
            return ['status' => 'expired'];
        }
        $pending = Cache::pull($this->key($userId, $eventId, $token));
        if (! is_array($pending)) {
            return ['status' => 'expired'];
        }
        $rows = array_merge($pending['ready'] ?? [], $includePossible ? ($pending['possible'] ?? []) : []);
        try {
            $created = DB::transaction(function () use ($eventId, $rows): array {
                DB::table('events')->useWritePdo()->where('id', $eventId)->lockForUpdate()->first(['id']);
                [$pairs] = $this->existing($eventId);
                $fresh = [];
                foreach ($rows as $payload) {
                    $pair = self::nameKey($payload['name'])."\0".$payload['phone_number'];
                    if (! isset($pairs[$pair])) {
                        $pairs[$pair] = true;
                        $fresh[] = $payload;
                    }
                }

                return $fresh === [] ? [] : $this->guests->create($eventId, $fresh);
            });
        } catch (OfflineEventLockedException) {
            return ['status' => 'locked'];
        }
        $this->studio->activity($eventId, $userId, 'guests_imported', null, ['guests' => count($created), 'source' => (string) ($pending['source'] ?? 'file')]);

        $skipped = count($rows) - count($created) + ($includePossible ? 0 : count($pending['possible'] ?? [])) + (int) ($pending['other'] ?? 0);

        return ['status' => 'imported', 'created' => count($created), 'skipped' => $skipped,
            'ids' => array_map(fn ($guest) => (int) $guest->id, $created)];
    }

    /** @return array{0: array<string, true>, 1: array<string, true>, 2: array<string, true>} pairs, phones, names */
    private function existing(int $eventId): array
    {
        $pairs = [];
        $phones = [];
        $names = [];
        foreach (DB::table('guests')->useWritePdo()->where('event_id', $eventId)->get(['name', 'phone_number']) as $guest) {
            $name = self::nameKey((string) $guest->name);
            $phone = (string) $guest->phone_number;
            $pairs[$name."\0".$phone] = true;
            $names[$name] = true;
            if ($phone !== '') {
                $phones[$phone] = true;
            }
        }

        return [$pairs, $phones, $names];
    }

    private function key(int $userId, int $eventId, string $token): string
    {
        return 'guest-import:'.$userId.':'.$eventId.':'.hash('sha256', $token);
    }

    private static function nameKey(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }
}
