<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * NUB week runs Saturday → Friday. Days are stored as 3-letter codes.
 */
class Days
{
    public const ALL = [
        'SAT' => 'Saturday',
        'SUN' => 'Sunday',
        'MON' => 'Monday',
        'TUE' => 'Tuesday',
        'WED' => 'Wednesday',
        'THU' => 'Thursday',
        'FRI' => 'Friday',
    ];

    public static function codes(): array
    {
        return array_keys(self::ALL);
    }

    public static function name(?string $code): string
    {
        return self::ALL[$code] ?? (string) $code;
    }

    public static function short(?string $code): string
    {
        return ucfirst(strtolower((string) $code));
    }

    /** Parse "Saturday", "sat", "SATURDAY " … into SAT. */
    public static function parse(?string $value): ?string
    {
        $v = strtoupper(trim((string) $value));
        if ($v === '') {
            return null;
        }
        foreach (self::ALL as $code => $name) {
            if ($v === $code || $v === strtoupper($name) || str_starts_with($v, $code)) {
                return $code;
            }
        }
        return null;
    }

    public static function fromDate(CarbonInterface $date): string
    {
        return strtoupper($date->format('D')); // SAT, SUN ...
    }

    public static function order(string $code): int
    {
        return array_search($code, self::codes(), true) ?: 0;
    }
}
