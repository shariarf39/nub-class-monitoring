<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Fixed breaks that are not teaching time. A time slot that falls mostly inside one is not counted
 * anywhere in capacity: not as used, not as idle.
 *  - Friday Jumu'ah break, 1:00 – 2:10 PM (so Friday's Slot 4, 1:00 – 2:20, is a break)
 */
class Breaks
{
    /** [day, start, end] */
    public const LIST = [
        ['FRI', '13:00', '14:10', "Jumu'ah break"],
    ];

    /** Whether the slot is a break on that day (the break covers at least half of the slot). */
    public static function isBreak(string $day, $slot): bool
    {
        return self::nameFor($day, $slot) !== null;
    }

    public static function nameFor(string $day, $slot): ?string
    {
        $s = Time::toMinutes($slot->start_time);
        $e = Time::toMinutes($slot->end_time);
        foreach (self::LIST as [$d, $bs, $be, $name]) {
            if ($d !== $day) {
                continue;
            }
            $overlap = min($e, Time::toMinutes($be)) - max($s, Time::toMinutes($bs));
            if ($overlap > 0 && $overlap * 2 >= $e - $s) {
                return $name;
            }
        }
        return null;
    }

    /** day => [slotId => name] for the given slots. */
    public static function map(Collection $slots): array
    {
        $out = [];
        foreach (Days::codes() as $day) {
            foreach ($slots as $s) {
                if ($n = self::nameFor($day, $s)) {
                    $out[$day][$s->id] = $n;
                }
            }
        }
        return $out;
    }

    /**
     * Slots shown for a shift filter. "Evening" means the evening programmes' hours: Saturday – Thursday
     * from 5:30 PM, and all of Friday, so every slot is loaded and Sat–Thu day slots are closed.
     */
    public static function slotsFor(?string $shift): Collection
    {
        return \App\Models\TimeSlot::ordered($shift === 'evening' ? null : $shift);
    }

    /**
     * day => [slotId => label]: cells left out by the shift filter.
     *  - "Day": Friday (the evening programmes' day), so day hours are 6 days × 6 slots
     *  - "Evening": the Sat–Thu day slots
     */
    public static function closedFor(Collection $slots, ?string $shift): array
    {
        $out = [];
        foreach (Days::codes() as $day) {
            if ($shift === 'day' && $day === 'FRI') {
                foreach ($slots as $s) {
                    $out[$day][$s->id] = 'evening programmes';
                }
            }
            if ($shift === 'evening' && $day !== 'FRI') {
                foreach ($slots->where('shift', 'day') as $s) {
                    $out[$day][$s->id] = 'day hours';
                }
            }
        }
        return $out;
    }

    /** Breaks plus closed cells: neither is counted as a room-slot. */
    public static function merge(array $breaks, array $closed): array
    {
        foreach ($closed as $day => $ids) {
            foreach ($ids as $id => $_) {
                $breaks[$day][$id] ??= 'Not in this shift';
            }
        }
        return $breaks;
    }

    /** The slot ids of a day that are teaching time (breaks removed), in order. */
    public static function open(string $day, array $slotIds, array $map): array
    {
        return array_values(array_filter($slotIds, fn ($id) => ! isset($map[$day][$id])));
    }
}
