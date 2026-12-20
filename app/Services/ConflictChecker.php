<?php

namespace App\Services;

use App\Models\ClassSchedule;
use App\Models\Room;
use App\Support\Time;
use Illuminate\Support\Collection;

/**
 * Checks a planned class against the saved routine (and against other planned classes in the same batch).
 *
 *  - room:    the room already has a class at that time            (blocks saving unless "allow clash")
 *  - faculty: the same teacher (initials, same department) is busy  (warning)
 *  - section: the same section of the department already has a class (warning)
 *
 * Odd/even-week classes only clash with "every week" classes or the same parity.
 */
class ConflictChecker
{
    /** @var array<int, Collection> semester_id.day => classes, cached for one request */
    private array $cache = [];

    /**
     * @param  array{semester_id:int,department_id:int,room_id:?int,day:string,start_time:string,end_time:string,week_pattern:string,faculty:?string,section:?string}  $c
     * @param  array<int, array>  $batch  other planned classes (same shape), checked against each other
     * @return array{room: string[], faculty: string[], section: string[]}
     */
    public function check(array $c, array $batch = [], ?int $ignoreId = null): array
    {
        $out = ['room' => [], 'faculty' => [], 'section' => []];
        $s = Time::toMinutes($c['start_time']);
        $e = Time::toMinutes($c['end_time']);
        if ($s === null || $e === null || $e <= $s) {
            return $out;
        }
        $fac = strtoupper(trim((string) ($c['faculty'] ?? '')));
        $sec = strtoupper(trim((string) ($c['section'] ?? '')));
        $week = $c['week_pattern'] ?? 'all';

        foreach ($this->classes((int) $c['semester_id'], $c['day']) as $x) {
            if ($ignoreId && $x->id === $ignoreId) {
                continue;
            }
            if (Time::overlap($s, $e, $x->startMinutes(), $x->endMinutes()) <= 0 || ! $this->weeksMeet($week, $x->week_pattern)) {
                continue;
            }
            $what = $x->course_code.($x->section ? " {$x->section}" : '')." ({$x->department->code}, {$x->timeRange()})";
            if (! empty($c['room_id']) && $x->room_id === (int) $c['room_id']) {
                $out['room'][] = "Room is taken by {$what}";
            }
            if ($fac !== '' && $x->department_id === (int) $c['department_id'] && strtoupper((string) $x->faculty) === $fac) {
                $out['faculty'][] = "{$fac} already teaches {$what} in {$x->room?->label()}";
            }
            if ($sec !== '' && $x->department_id === (int) $c['department_id'] && strtoupper((string) $x->section) === $sec && $x->course_code !== strtoupper((string) ($c['course_code'] ?? ''))) {
                $out['section'][] = "Section {$sec} already has {$what}";
            }
        }

        foreach ($batch as $i => $o) {
            if (($o['day'] ?? null) !== $c['day']) {
                continue;
            }
            $os = Time::toMinutes($o['start_time'] ?? '');
            $oe = Time::toMinutes($o['end_time'] ?? '');
            if ($os === null || $oe === null || Time::overlap($s, $e, $os, $oe) <= 0 || ! $this->weeksMeet($week, $o['week_pattern'] ?? 'all')) {
                continue;
            }
            $row = 'row '.($i + 1);
            if (! empty($c['room_id']) && (int) ($o['room_id'] ?? 0) === (int) $c['room_id']) {
                $out['room'][] = "Same room as {$row} in this list";
            }
            if ($fac !== '' && strtoupper(trim((string) ($o['faculty'] ?? ''))) === $fac && (int) ($o['department_id'] ?? 0) === (int) $c['department_id']) {
                $out['faculty'][] = "{$fac} is also in {$row} at that time";
            }
            if ($sec !== '' && strtoupper(trim((string) ($o['section'] ?? ''))) === $sec && (int) ($o['department_id'] ?? 0) === (int) $c['department_id']) {
                $out['section'][] = "Section {$sec} is also in {$row} at that time";
            }
        }

        return $out;
    }

    /**
     * Rooms free for a planned class, the department's allocated rooms first.
     * @return Collection<int, array{id:int,label:string,free:bool,busy_by:?string,own:bool,capacity:?int,type:string}>
     */
    public function roomOptions(int $semesterId, string $day, string $start, string $end, string $week, ?int $departmentId): Collection
    {
        $s = Time::toMinutes($start);
        $e = Time::toMinutes($end);
        $busy = [];
        if ($s !== null && $e !== null && $e > $s) {
            foreach ($this->classes($semesterId, $day) as $x) {
                if (Time::overlap($s, $e, $x->startMinutes(), $x->endMinutes()) > 0 && $this->weeksMeet($week, $x->week_pattern)) {
                    $busy[$x->room_id] ??= trim("{$x->course_code} {$x->section}")." · {$x->department->code}";
                }
            }
        }
        $own = $departmentId
            ? \App\Models\RoomAllocation::where('semester_id', $semesterId)->where('department_id', $departmentId)->pluck('room_id')->flip()->all()
            : [];

        return Room::where('is_active', true)->get()
            ->map(fn (Room $r) => [
                'id' => $r->id, 'label' => $r->label(), 'free' => ! isset($busy[$r->id]), 'busy_by' => $busy[$r->id] ?? null,
                'own' => isset($own[$r->id]), 'capacity' => $r->capacity, 'type' => $r->type,
            ])
            ->sortBy(fn ($r) => [! $r['own'], ! $r['free'], $r['label']])
            ->values();
    }

    private function classes(int $semesterId, string $day): Collection
    {
        return $this->cache[$semesterId.'.'.$day] ??= ClassSchedule::with(['department', 'room'])
            ->where('semester_id', $semesterId)->where('day', $day)->get();
    }

    private function weeksMeet(string $a, string $b): bool
    {
        return $a === 'all' || $b === 'all' || $a === $b;
    }
}
