<?php

namespace App\Support;

/**
 * Sequential single-hue (blue, light → dark) scale for utilisation heatmaps.
 * Colour is never the only cue: cells always show the number and/or a level label.
 */
class Heat
{
    /** blue ramp steps 100 → 700 */
    private const RAMP = ['#f3f8fe', '#cce3fd', '#9dc8f7', '#6aabf1', '#338ced', '#2370cd', '#1757ac', '#0e3d7e'];

    public static function bg(float $pct, float $max = 100): string
    {
        if ($pct <= 0) {
            return '#f8fafc';
        }
        $t = $max > 0 ? max(0, min(1, $pct / $max)) : 0;
        $pos = $t * (count(self::RAMP) - 1);
        $i = (int) floor($pos);
        $j = min($i + 1, count(self::RAMP) - 1);
        $k = $pos - $i;
        $a = sscanf(self::RAMP[$i], '#%02x%02x%02x');
        $b = sscanf(self::RAMP[$j], '#%02x%02x%02x');
        $c = array_map(fn ($n) => (int) round($a[$n] + ($b[$n] - $a[$n]) * $k), [0, 1, 2]);
        return sprintf('rgb(%d,%d,%d)', ...$c);
    }

    public static function fg(float $pct, float $max = 100): string
    {
        $t = $max > 0 ? $pct / $max : 0;
        return $t > 0.55 ? '#ffffff' : '#191919';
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
            'Medium' => 'background:#338ced;color:#fff',
            'Low' => 'background:#cce3fd;color:#0e3d7e',
            default => 'background:#efefef;color:#666',
        };
        return '<span class="badge" style="'.$style.'"><i class="bi '.$icon.'"></i> '.e($level).'</span>';
    }
}
