<?php

namespace App\Support;

use App\Models\RoomAllocation;
use App\Models\Semester;

/**
 * Which department each room is allocated to (day / evening shift) in a semester,
 * with a small coloured tag for showing ownership next to a room anywhere in the UI.
 */
class RoomOwners
{
    /** @var array<int, array<int, array{day: ?\App\Models\Department, evening: ?\App\Models\Department}>> */
    private static array $cache = [];

    /** @return array<int, array{day: ?\App\Models\Department, evening: ?\App\Models\Department}> */
    public static function map(?int $semesterId = null): array
    {
        $semesterId ??= Semester::current()?->id;
        if (! $semesterId) {
            return [];
        }
        if (! isset(self::$cache[$semesterId])) {
            $map = [];
            foreach (RoomAllocation::with('department')->where('semester_id', $semesterId)->whereNotNull('department_id')->get() as $a) {
                $map[$a->room_id][$a->shift] = $a->department;
            }
            self::$cache[$semesterId] = array_map(fn ($r) => ['day' => $r['day'] ?? null, 'evening' => $r['evening'] ?? null], $map);
        }
        return self::$cache[$semesterId];
    }

    public static function forget(): void
    {
        self::$cache = [];
    }

    /** HTML tag(s): "CSE" when one department holds the room, "CSE · EEE(E)" when day and evening differ. */
    public static function tag(int $roomId, ?int $semesterId = null): string
    {
        $o = self::map($semesterId)[$roomId] ?? null;
        if (! $o || (! $o['day'] && ! $o['evening'])) {
            return '';
        }
        $out = [];
        if ($o['day'] && $o['evening'] && $o['day']->id === $o['evening']->id) {
            $out[] = self::one($o['day'], 'Allocated to '.$o['day']->code.' (day and evening)', '');
        } else {
            if ($o['day']) {
                $out[] = self::one($o['day'], 'Allocated to '.$o['day']->code.' (day shift)', '');
            }
            if ($o['evening']) {
                $out[] = self::one($o['evening'], 'Allocated to '.$o['evening']->code.' (evening shift)', '<i class="bi bi-moon-stars-fill"></i>');
            }
        }
        return '<span class="owner-tags">'.implode('', $out).'</span>';
    }

    private static function one(\App\Models\Department $d, string $title, string $icon): string
    {
        return sprintf('<span class="owner-tag" style="background:%s;color:%s" title="%s">%s%s</span>',
            e($d->color), $d->textColor(), e($title), $icon, e($d->code));
    }
}
