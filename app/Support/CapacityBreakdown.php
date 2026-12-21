<?php

namespace App\Support;

/**
 * Room-slot counts split by room type (classroom / lab) and by hours:
 *  - all  : every slot in the window
 *  - core : without the first and the last slot of each day in the window (e.g. 8:00 and 4:00 for a day department)
 *
 * Shape: [type => [all|core => [total, own, other, idle]], 'rooms' => [type => n]]
 */
class CapacityBreakdown
{
    public const TYPES = ['classroom' => 'Classrooms', 'lab' => 'Labs'];

    public static function make(): array
    {
        $zero = ['total' => 0, 'own' => 0.0, 'other' => 0.0];
        $bd = ['rooms' => ['classroom' => [], 'lab' => []]];
        foreach (array_keys(self::TYPES) as $t) {
            $bd[$t] = ['all' => $zero, 'core' => $zero];
        }
        return $bd;
    }

    public static function type(?string $roomType): string
    {
        return $roomType === 'lab' ? 'lab' : 'classroom';
    }

    /** True for the first or the last slot id of a day's window. */
    public static function isEdge(int $slotId, array $windowSlotIds): bool
    {
        return $windowSlotIds !== [] && ($slotId === reset($windowSlotIds) || $slotId === end($windowSlotIds));
    }

    public static function add(array &$bd, string $type, int $roomId, bool $edge, float $own, float $other): void
    {
        $bd['rooms'][$type][$roomId] = true;
        foreach ($edge ? ['all'] : ['all', 'core'] as $k) {
            $bd[$type][$k]['total']++;
            $bd[$type][$k]['own'] += $own;
            $bd[$type][$k]['other'] += $other;
        }
    }

    /** Rounds, adds idle and the all-rooms total. */
    public static function finish(array $bd): array
    {
        $out = ['rooms' => array_map('count', $bd['rooms'])];
        $out['rooms']['all'] = $out['rooms']['classroom'] + $out['rooms']['lab'];
        foreach (['all', 'core'] as $k) {
            $raw = ['total' => 0, 'own' => 0.0, 'other' => 0.0];
            foreach (array_keys(self::TYPES) as $t) {
                $out[$t][$k] = self::round($bd[$t][$k]);
                foreach ($raw as $f => $_) {
                    $raw[$f] += $bd[$t][$k][$f];
                }
            }
            $out['all'][$k] = self::round($raw);
        }
        return $out;
    }

    /** Same rounding as the capacity card: idle = round(total - used). */
    private static function round(array $v): array
    {
        $own = round($v['own']);
        $other = round($v['other']);
        return ['total' => $v['total'], 'own' => $own, 'other' => $other, 'idle' => (int) max(0, round($v['total'] - $v['own'] - $v['other']))];
    }
}
