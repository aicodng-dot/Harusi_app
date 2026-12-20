<?php

namespace App\Services\Events;

use App\Services\Sharing\ShareMessage;
use App\Support\EventTypes;
use Illuminate\Support\Carbon;

/**
 * Workflow 02 event details (type, name, date, time, location), validated the same
 * way for the website create/edit forms and the Android app API.
 */
class CustomerEventForm
{
    public const NAME_MAX = 160;

    public const VENUE_MAX = 160;

    /**
     * @param  array<string, mixed>  $input  event_type, event_name, event_date (Y-m-d), event_time (H:i), venue_name,
     *                                       and support_phone when the edit form sends it
     * @param  object|null  $existing  the event being edited: its saved date may stay in the past and
     *                                 an earlier "other" type may be kept
     * @return array{0: array<string, string|null>, 1: array<string, string>, 2: array<string, string>}
     *                                                                                                  [details, errors, cleaned input for re-display]
     */
    public function validate(array $input, string $language, ?object $existing = null): array
    {
        $t = fn (string $key) => __('customer_events.form.errors.'.$key, [], $language);
        $clean = [
            'event_type' => is_string($input['event_type'] ?? null) ? trim($input['event_type']) : '',
            'event_name' => $this->text($input['event_name'] ?? ''),
            'event_date' => is_string($input['event_date'] ?? null) ? trim($input['event_date']) : '',
            'event_time' => is_string($input['event_time'] ?? null) ? trim($input['event_time']) : '',
            'venue_name' => $this->text($input['venue_name'] ?? ''),
        ];
        $errors = [];

        $keepsOther = $existing !== null && ($existing->event_type ?? null) === 'other' && $clean['event_type'] === 'other';
        if (! EventTypes::isCreatable($clean['event_type']) && ! $keepsOther) {
            $errors['event_type'] = $t('type');
        }

        if ($clean['event_name'] === null || mb_strlen($clean['event_name']) > self::NAME_MAX) {
            $errors['event_name'] = $t('name_invalid');
        } elseif ($clean['event_name'] === '') {
            $errors['event_name'] = $t('name_required');
        }

        $date = null;
        if ($clean['event_date'] === '') {
            $errors['event_date'] = $t('date_required');
        } elseif (preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $clean['event_date'], $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $errors['event_date'] = $t('date_invalid');
        } else {
            $date = $clean['event_date'];
            // Wall-clock dates compared in the application timezone.
            $today = Carbon::today(config('app.timezone'));
            $unchanged = $existing !== null && $existing->event_date !== null
                && Carbon::parse($existing->event_date)->toDateString() === $date;
            if ($date < $today->toDateString() && ! $unchanged) {
                $errors['event_date'] = $t('date_past');
            } elseif ($date > $today->copy()->addYears(10)->toDateString()) {
                $errors['event_date'] = $t('date_far');
            }
        }

        $time = null;
        if ($clean['event_time'] === '') {
            $errors['event_time'] = $t('time_required');
        } elseif (preg_match('/\A([01]\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?\z/', $clean['event_time'], $m) !== 1) {
            $errors['event_time'] = $t('time_invalid');
        } else {
            $time = $m[1].':'.$m[2];
        }

        if ($clean['venue_name'] === null || mb_strlen($clean['venue_name']) > self::VENUE_MAX) {
            $errors['venue_name'] = $t('location_invalid');
        } elseif ($clean['venue_name'] === '') {
            $errors['venue_name'] = $t('location_required');
        }

        $details = [
            'event_type' => $clean['event_type'],
            'event_name' => (string) $clean['event_name'],
            'event_date' => (string) $date,
            'event_time' => (string) $time,
            'venue_name' => (string) $clean['venue_name'],
        ];

        // Optional organizer support number (edit only), stored in international form.
        if (array_key_exists('support_phone', $input)) {
            $support = $this->text($input['support_phone']);
            $clean['support_phone'] = $support;
            $details['support_phone'] = null;
            if ($support === null || mb_strlen($support) > 40) {
                $errors['support_phone'] = __('customer_manage.event.support_invalid', [], $language);
            } elseif ($support !== '') {
                $digits = ShareMessage::phoneDigits($support);
                if ($digits === '') {
                    $errors['support_phone'] = __('customer_manage.event.support_invalid', [], $language);
                } else {
                    $details['support_phone'] = '+'.$digits;
                }
            }
        }

        $display = array_map(fn ($value) => is_string($value) ? $value : '', $clean);

        return [$errors === [] ? $details : [], $errors, $display];
    }

    /** Trimmed single-line text; null when the value is not a clean UTF-8 string. */
    private function text(mixed $value): ?string
    {
        if ($value === null) {
            return '';
        }
        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8') || preg_match('/[\p{Cc}\p{Cf}]/u', $value) !== 0) {
            return null;
        }

        return preg_replace('/\A[\p{Z}\s]+|[\p{Z}\s]+\z/u', '', $value) ?? '';
    }
}
