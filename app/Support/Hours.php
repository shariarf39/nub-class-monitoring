<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * University working hours for room booking and free-room lists.
 *  - Saturday – Thursday the day ends at 5:20 PM (end of Slot 6). The evening slots on those days are
 *    used only by evening programmes' routine classes; they are shown apart and cannot be booked.
 *  - Friday is a full teaching day (evening programmes), so every slot can be booked.
 */
class Hours
{
    public const DAY_END = '17:20';

    public const FULL_DAYS = ['FRI'];

    /** Whether a slot (or time range starting at $start) is after hours on that day. */
    public static function afterHours(string $day, $slot): bool
    {
        return ! in_array($day, self::FULL_DAYS, true)
            && Time::toMinutes($slot->start_time) >= Time::toMinutes(self::DAY_END);
    }

    /** Whether a booking from $start to $end can be made on that day. */
    public static function bookable(string $day, string $end): bool
    {
        return in_array($day, self::FULL_DAYS, true) || Time::toMinutes($end) <= Time::toMinutes(self::DAY_END);
    }

    public static function bookableOn(Carbon $date, string $end): bool
    {
        return self::bookable(Days::fromDate($date), $end);
    }

    /** How late the evening programmes' hours are counted in capacity (Super Admin → Counting hours). */
    public const EVENING_UNTIL = [
        '18:50' => '6:50 PM (to the end of Evening 1)',
        '20:20' => '8:20 PM (to the end of Evening 2)',
        '21:30' => '9:30 PM (to the end of Evening 3)',
    ];

    public const EVENING_UNTIL_DEFAULT = '18:50';

    public static function eveningUntil(): string
    {
        $v = \App\Models\Setting::get('evening_count_until', self::EVENING_UNTIL_DEFAULT);
        return array_key_exists($v, self::EVENING_UNTIL) ? $v : self::EVENING_UNTIL_DEFAULT;
    }

    /** "6:50 PM" */
    public static function eveningUntilLabel(): string
    {
        return Time::pretty(self::eveningUntil());
    }

    /**
     * Whether a slot counts in capacity only when a class is held there (as used, never as idle):
     * Friday slots that end after the evening counting limit (default 6:50 PM).
     */
    public static function usedOnly(string $day, $slot): bool
    {
        return $day === 'FRI' && Time::toMinutes($slot->end_time) > Time::toMinutes(self::eveningUntil());
    }

    public const NOT_COUNTED = 'After 5:20 PM · not counted';

    /**
     * Whether a slot is left out of capacity altogether, like a break: Saturday – Thursday after
     * 5:20 PM. Evening programmes teach only on Friday, so these hours are neither idle nor used,
     * even where a routine lists a class.
     */
    public static function notCounted(string $day, $slot): bool
    {
        return self::afterHours($day, $slot);
    }

    /** Adds the not-counted cells to a breaks map (day => [slotId => label]). */
    public static function withNotCounted(array $breaks, $slots): array
    {
        foreach (\App\Support\Days::codes() as $d) {
            foreach ($slots as $s) {
                if (self::notCounted($d, $s) && ! isset($breaks[$d][$s->id])) {
                    $breaks[$d][$s->id] = self::NOT_COUNTED;
                }
            }
        }
        return $breaks;
    }

    public static function message(): string
    {
        return 'Saturday to Thursday the day ends at 5:20 PM, so a room can be booked only until 5:20 PM. Evening hours can be booked on Friday.';
    }
}
