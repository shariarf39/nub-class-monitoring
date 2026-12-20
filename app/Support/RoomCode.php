<?php

namespace App\Support;

/**
 * Normalises the many ways rooms are written in routines:
 *  "401", "108-TB", "B003", "B-003(MB)", "406(LAB)", "412(LAB-EEE)", "406 \n (MB)",
 *  "606 (MB)", "SB-007(A)MB", "313(A)TB", "419(PHYSICS-LAB)" ...
 * into [number, building] where building is TB | MB | BASEMENT.
 */
class RoomCode
{
    public const BUILDINGS = [
        'TB' => 'Textile Building (TB)',
        'MB' => 'Main Building (MB)',
        'BASEMENT' => 'Basement (MB)',
    ];

    /** @return array{number:string,building:string,code:string,is_lab:bool,explicit:bool}|null */
    public static function parse(?string $label, string $defaultBuilding = 'MB'): ?array
    {
        $raw = strtoupper(trim(preg_replace('/\s+/', ' ', (string) $label)));
        if ($raw === '' || ! preg_match('/\d/', $raw)) {
            return null;
        }

        $isLab = str_contains($raw, 'LAB');
        $explicit = str_contains($raw, 'TB') || str_contains($raw, 'MB');
        $building = str_contains($raw, 'TB') ? 'TB' : (str_contains($raw, 'MB') ? 'MB' : $defaultBuilding);

        $s = $raw;
        $s = preg_replace('/\((?:[A-Z\- ]*LAB[A-Z\- ]*)\)/', '', $s); // (LAB), (LAB-EEE), (PHYSICS-LAB)
        $s = preg_replace('/\(?\s*(MB|TB)\s*\)?/', '', $s);           // (MB), -TB, MB suffix
        $s = preg_replace('/[^A-Z0-9]/', '', $s);                     // drop - ( ) | spaces

        if ($s === '' || ! preg_match('/\d/', $s)) {
            return null;
        }

        $number = $s;
        if (preg_match('/^S?B\d/', $number)) {
            $building = 'BASEMENT';
        }

        return [
            'number' => $number,
            'building' => $building,
            'code' => self::code($number, $building),
            'is_lab' => $isLab,
            'explicit' => $explicit || $building === 'BASEMENT',
        ];
    }

    public static function code(string $number, string $building): string
    {
        return $number.'-'.($building === 'TB' ? 'TB' : 'MB');
    }

    public static function floor(string $number): ?int
    {
        if (preg_match('/^S?B/', $number)) {
            return 0;
        }
        if (preg_match('/^(\d)\d{2}/', $number, $m)) {
            return (int) $m[1];
        }
        return null;
    }
}
