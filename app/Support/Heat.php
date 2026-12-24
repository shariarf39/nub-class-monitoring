<?php

namespace App\Support;

/**
 * Busy-level colours for heatmaps, bars and badges, by how full the rooms are:
 *  - red   = high density (80% or more of rooms in use: peak hours)
 *  - blue  = moderate density (45 – 79%)
 *  - green = comfortable (under 45%)
 *  - light grey = idle (no room in use)
 * Colour is never the only cue: cells always show the number and/or a level label.
 */
class Heat
{
    public const HIGH = 80;

    public const MEDIUM = 45;

    /** [from %, to %, light colour, dark colour] */
    private const BANDS = [
        [0, 45, '#dcfce7', '#4ade80'],     // green: comfortable
        [45, 80, '#bfdbfe', '#2563eb'],    // blue: moderate
        [80, 100, '#f87171', '#b91c1c'],   // red: high density
    ];

    /** A percentage (max 100), or a count/hours shown as a share of $max. */
    public static function bg(float $pct, float $max = 100): string
    {
        $pct = self::scale($pct, $max);
        if ($pct <= 0) {
            return '#f8fafc';
        }
        foreach (self::BANDS as [$from, $to, $light, $dark]) {
            if ($pct < $to || $to === 100) {
                $k = max(0, min(1, ($pct - $from) / ($to - $from)));
                $a = sscanf($light, '#%02x%02x%02x');
                $b = sscanf($dark, '#%02x%02x%02x');
                $c = array_map(fn ($n) => (int) round($a[$n] + ($b[$n] - $a[$n]) * $k), [0, 1, 2]);
                return sprintf('rgb(%d,%d,%d)', ...$c);
            }
        }
        return self::BANDS[2][3];
    }

    private static function scale(float $v, float $max): float
    {
        return $max == 100 || $max <= 0 ? $v : $v / $max * 100;
    }

    public static function fg(float $pct, float $max = 100): string
    {
        $pct = self::scale($pct, $max);
        if ($pct >= self::HIGH) {
            return '#ffffff';
        }
        if ($pct >= self::MEDIUM) {
            return $pct >= 62 ? '#ffffff' : '#0f172a';
        }
        return '#14532d';
    }

    /** Swatches for a colour key: [style, label] */
    public static function key(): array
    {
        return [
            ['background:#dc2626', 'Red: high density (80%+ busy, peak)'],
            ['background:#3b82f6', 'Blue: moderate (45–79%)'],
            ['background:#86efac', 'Green: comfortable (under 45%)'],
            ['background:#f8fafc;border:1px solid #e2e8f0', 'Idle: no room in use'],
        ];
    }

    public static function levelBadge(string $level): string
    {
        $icon = match ($level) {
            'High' => 'bi-arrow-up-circle-fill',
            'Medium' => 'bi-dash-circle-fill',
            'Low' => 'bi-arrow-down-circle',
            default => 'bi-circle',
        };
        $style = match ($level) {
            'High' => 'background:#dc2626;color:#fff',
            'Medium' => 'background:#2563eb;color:#fff',
            'Low' => 'background:#bbf7d0;color:#14532d',
            default => 'background:#efefef;color:#666',
        };
        return '<span class="badge" style="'.$style.'"><i class="bi '.$icon.'"></i> '.e($level).'</span>';
    }

    /**
     * Traffic of each slot in a routine: classes per slot, compared with the busiest slot.
     * Red = the busiest (85%+ of the top), blue = medium (50–84%), green = the rest.
     * @param array<int,int> $counts slotId => classes
     * @return array<int,array{n:int,level:string}>
     */
    public static function slotTraffic(array $counts): array
    {
        $max = max([0, ...array_values($counts)]);
        $out = [];
        foreach ($counts as $id => $n) {
            $r = $max ? $n / $max : 0;
            $out[$id] = ['n' => $n, 'level' => ! $n ? 'none' : ($r >= .85 ? 'high' : ($r >= .5 ? 'medium' : 'low'))];
        }
        return $out;
    }
}
