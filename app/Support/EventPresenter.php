<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** Display values for a customer event row, shared by the Workflow 02 views and the app API. */
final class EventPresenter
{
    private function __construct() {}

    public static function typeLabel(?string $type, string $language): ?string
    {
        return EventTypes::isKnown($type) ? __('customer_events.types.'.$type, [], $language) : null;
    }

    /** "19 Dec 2026" in the chosen language, or null when no date is set. */
    public static function date(mixed $date, string $language): ?string
    {
        if ($date === null || $date === '') {
            return null;
        }

        return Carbon::parse(substr((string) $date, 0, 10))->locale($language)->isoFormat('D MMM YYYY');
    }

    /** "17:00" (24-hour, as entered), or null. */
    public static function time(mixed $time): ?string
    {
        return is_string($time) && preg_match('/\A(\d{2}):(\d{2})/', $time, $m) === 1 ? $m[1].':'.$m[2] : null;
    }

    public static function isoDate(mixed $date): ?string
    {
        return $date === null || $date === '' ? null : substr((string) $date, 0, 10);
    }
}
