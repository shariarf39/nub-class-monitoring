<?php

namespace App\Support;

class Time
{
    /** "08:00:00" → 480 */
    public static function toMinutes(?string $time): int
    {
        if (! $time) {
            return 0;
        }
        [$h, $m] = array_map('intval', array_pad(explode(':', $time), 2, 0));
        return $h * 60 + $m;
    }

    public static function fromMinutes(int $minutes): string
    {
        return sprintf('%02d:%02d:00', intdiv($minutes, 60), $minutes % 60);
    }

    /** 08:00:00 → 8:00 AM */
    public static function pretty(?string $time): string
    {
        if (! $time) {
            return '';
        }
        $m = self::toMinutes($time);
        $h = intdiv($m, 60);
        $suffix = $h >= 12 ? 'PM' : 'AM';
        $h12 = $h % 12 === 0 ? 12 : $h % 12;
        return sprintf('%d:%02d %s', $h12, $m % 60, $suffix);
    }

    public static function range(?string $start, ?string $end): string
    {
        return self::pretty($start).' – '.self::pretty($end);
    }

    /**
     * Parse a single clock value. When no AM/PM is present, hours 1–7 are taken as PM
     * (university classes run 8 AM – 9:30 PM).
     */
    public static function parseClock(string $value): ?int
    {
        $v = strtoupper(trim(str_replace('.', ':', $value)));
        if (! preg_match('/^(\d{1,2})(?::(\d{2}))?\s*(AM|PM)?$/', $v, $m)) {
            return null;
        }
        $h = (int) $m[1];
        $min = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : 0;
        $ampm = $m[3] ?? null;
        if ($ampm === 'PM' && $h < 12) {
            $h += 12;
        } elseif ($ampm === 'AM' && $h === 12) {
            $h = 0;
        } elseif (! $ampm && $h >= 1 && $h <= 7) {
            $h += 12;
        }
        if ($h > 23 || $min > 59) {
            return null;
        }
        return $h * 60 + $min;
    }

    /** "8:00 AM - 9:20 AM", "9:40- 10:30", "2.30pm-3.30pm" → [start, end] minutes */
    public static function parseRange(?string $value): ?array
    {
        $v = trim(preg_replace('/\s+/', ' ', (string) $value));
        if (! preg_match('/^(\d{1,2}[:.]\d{2}\s*(?:[AaPp][Mm])?)\s*[-–—to]+\s*(\d{1,2}[:.]\d{2}\s*(?:[AaPp][Mm])?)$/u', $v, $m)) {
            return null;
        }
        $start = self::parseClock($m[1]);
        $end = self::parseClock($m[2]);
        if ($start === null || $end === null) {
            return null;
        }
        // "11:00-12:20" style without AM/PM: keep end after start
        if ($end <= $start && $end + 720 <= 24 * 60) {
            $end += 720;
        }
        return $end > $start ? [$start, $end] : null;
    }

    /** Accepts "08:00", "8:00 AM", Excel fraction (0.333) etc. */
    public static function normalize($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value) && (float) $value < 1) {
            return self::fromMinutes((int) round((float) $value * 1440));
        }
        $min = self::parseClock((string) $value);
        if ($min === null && preg_match('/^(\d{1,2}):(\d{2}):\d{2}$/', (string) $value, $m)) {
            $min = (int) $m[1] * 60 + (int) $m[2];
        }
        return $min === null ? null : self::fromMinutes($min);
    }

    public static function overlap(int $aStart, int $aEnd, int $bStart, int $bEnd): int
    {
        return max(0, min($aEnd, $bEnd) - max($aStart, $bStart));
    }
}
