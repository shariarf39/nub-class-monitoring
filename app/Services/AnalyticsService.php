<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\ClassSchedule;
use App\Models\Department;
use App\Models\Room;
use App\Models\RoomAllocation;
use App\Models\Semester;
use App\Models\TimeSlot;
use App\Support\Breaks;
use App\Support\CapacityBreakdown;
use App\Support\Days;
use App\Support\RoomCode;
use App\Support\Time;
use Illuminate\Support\Collection;

/**
 * Room-utilisation analytics for a semester.
 *
 * A "cell" (room-slot) is one room × one weekday × one standard time slot.
 * A cell is occupied when a class covers a meaningful part of the slot (see AvailabilityService::occupies).
 * Odd/even-week labs count as half a cell.
 *
 * Shift windows (used to judge how well a department uses the rooms allocated to it):
 *  - day     : Saturday–Thursday, day slots
 *  - evening : Saturday–Thursday evening slots + all of Friday
 *
 * For speed, classes are converted once to plain arrays; all aggregation is single-pass.
 */
class AnalyticsService
{
    private Collection $slots;

    private Collection $rooms;

    /** @var array<int, ClassSchedule> */
    private array $models = [];

    /** @var array<int, array> plain class rows */
    private array $rows = [];

    /** occ[roomId][day][slotId][deptId] = weight */
    private array $occ = [];

    /** cellOcc[roomId][day][slotId] = min(1, total weight) */
    private array $cellOcc = [];

    /** day => [slotId => break name]: slots that are not teaching time (e.g. Friday's Jumu'ah break). */
    private array $breaks = [];

    /** Department filter (null = whole university). */
    private ?int $deptId = null;

    /** Rooms that form 100% for the percentages: all rooms, or the filtered department's allocated rooms. */
    private array $denIds = [];

    /** Rooms listed in room/building tables: all rooms, or the department's allocated rooms plus any other room it uses. */
    private Collection $scopeRooms;

    /** day => [slotId => true]: cells the shift filter leaves out (shown greyed, not counted) */
    private array $closed = [];

    /** day => [slotId => true]: Friday cells after the evening counting limit, counted only when used */
    private array $usedOnly = [];

    public function __construct(private AvailabilityService $availability) {}

    public function build(Semester $semester, array $filters = []): array
    {
        $this->slots = Breaks::slotsFor($filters['shift'] ?? null);
        $this->closed = Breaks::closedFor($this->slots, $filters['shift'] ?? null);
        // Sat–Thu after 5:20 PM is left out like a break (evening programmes teach only on Friday)
        $this->breaks = \App\Support\Hours::withNotCounted(Breaks::merge(Breaks::map($this->slots), $this->closed), $this->slots);
        // Friday slots after the evening counting limit: counted only where a class is held, never as idle
        $this->usedOnly = [];
        foreach (Days::codes() as $d) {
            foreach ($this->slots as $s) {
                if (\App\Support\Hours::usedOnly($d, $s) && ! isset($this->breaks[$d][$s->id])) {
                    $this->usedOnly[$d][$s->id] = true;
                }
            }
        }
        $this->rooms = Room::where('is_active', true)->where('in_capacity', true)
            ->when($filters['building'] ?? null, fn ($q, $b) => $q->where('building', $b))
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->get()->keyBy('id');

        $classes = ClassSchedule::with('department')
            ->where('semester_id', $semester->id)
            ->whereIn('room_id', $this->rooms->keys())
            ->get();

        $days = Days::codes();
        $departments = Department::orderBy('code')->get()->keyBy('id');
        $this->deptId = ! empty($filters['department_id']) && $departments->has((int) $filters['department_id']) ? (int) $filters['department_id'] : null;

        // university-wide pass: clashes, department ranking and the department × slot table always compare
        // against every department, then are narrowed to the chosen department
        $this->prepare($classes);
        $this->denIds = $this->rooms->keys()->all();
        $this->scopeRooms = $this->rooms;
        $clashes = $this->clashes();
        $departmentRows = $this->departmentStats($semester, $departments, $clashes);
        $departmentSlot = $this->departmentSlot($departments);
        $allocatedIds = [];
        $ranked = $departmentRows->whereNotNull('rank')->count();

        if ($this->deptId) {
            $id = $this->deptId;
            $clashes = [
                'room' => array_values(array_filter($clashes['room'], fn ($c) => $c['a']->department_id === $id || $c['b']->department_id === $id)),
                'faculty' => array_values(array_filter($clashes['faculty'], fn ($c) => $c['a']->department_id === $id)),
            ];
            $departmentRows = $departmentRows->filter(fn ($r) => $r['department']->id === $id)->values();
            $departmentSlot = array_values(array_filter($departmentSlot, fn ($r) => $r['code'] === $departments[$id]->code));

            $this->prepare($classes->where('department_id', $id));
            $allocatedIds = RoomAllocation::where('semester_id', $semester->id)->where('department_id', $id)
                ->whereIn('room_id', $this->rooms->keys())->distinct()->pluck('room_id')->all();
            $usedIds = array_values(array_unique(array_column($this->rows, 'room')));
            // percentages are out of the rooms allocated to the department; with no allocation, out of the rooms it uses
            $this->denIds = $allocatedIds ?: $usedIds;
            $this->scopeRooms = $this->rooms->only(array_unique(array_merge($allocatedIds, $usedIds)));
        }

        // a department's own hours (from its allocations, else its shift): cells outside them are greyed in the heatmap
        $hours = null;
        if ($this->deptId) {
            $shifts = RoomAllocation::where('semester_id', $semester->id)->where('department_id', $this->deptId)->distinct()->pluck('shift')->all()
                ?: [$departments[$this->deptId]->shift ?: 'day'];
            $hours = [];
            foreach ($shifts as $sh) {
                foreach ($this->shiftWindow($sh) as [$d, $ids]) {
                    foreach ($ids as $id) {
                        $hours[$d][$id] = true;
                    }
                }
            }
        }
        $heatmap = $this->heatmap($days, $hours);
        $slotTotals = $this->slotTotals($days);
        $dayTotals = $this->dayTotals($days);
        $roomCount = count($this->denIds);
        $denRooms = $this->rooms->only($this->denIds);
        $totalCells = max(1, (int) round($roomCount * $this->openCells($days) + $this->usedOnlySum()));
        $occupiedCells = $this->sumCells();

        $flat = collect($heatmap['cells'])->flatten(1);
        $peak = $flat->sortByDesc('occupied')->first();
        $low = $flat->filter(fn ($c) => $c['day'] !== 'FRI' && empty($c['off']) && empty($c['break']))->sortBy('occupied')->first();

        $roomStats = $this->roomStats($days);

        return [
            'summary' => [
                'rooms' => $roomCount,
                'classrooms' => $denRooms->where('type', 'classroom')->count(),
                'labs' => $denRooms->where('type', 'lab')->count(),
                'classes' => count($this->rows),
                'sections' => collect($this->rows)->map(fn ($r) => $r['dept'].'|'.$r['course'].'|'.$r['section'])->unique()->count(),
                'faculty' => collect($this->rows)->filter(fn ($r) => $r['faculty'])->map(fn ($r) => $r['dept'].'|'.$r['faculty'])->unique()->count(),
                'contact_hours' => round(array_sum(array_map(fn ($r) => $r['dur'] * $r['w'], $this->rows)) / 60, 1),
                'utilization' => round($occupiedCells / $totalCells * 100, 1),
                'occupied_cells' => round($occupiedCells),
                'free_cells' => (int) round($totalCells - $occupiedCells),
                'total_cells' => $totalCells,
                'peak' => $peak,
                'low' => $low,
                'busiest_day' => collect($dayTotals)->sortByDesc('pct')->first(),
                'quietest_day' => collect($dayTotals)->sortBy('pct')->first(),
                'busiest_slot' => collect($slotTotals)->sortByDesc('pct')->first(),
                'quietest_slot' => collect($slotTotals)->sortBy('pct')->first(),
                'room_clashes' => count($clashes['room']),
                'faculty_clashes' => count($clashes['faculty']),
                'never_used_rooms' => $roomStats->where('classes', 0)->count(),
                'breakdown' => $this->breakdown($days),
                'shifts' => $this->deptId ? null : $this->shiftParts($days),
            ],
            'heatmap' => $heatmap,
            'slotTotals' => $slotTotals,
            'dayTotals' => $dayTotals,
            'hourly' => $this->hourly($days),
            'buildings' => $this->buildingStats($days),
            'buildingSlot' => $this->buildingSlot($days),
            'departments' => $departmentRows,
            'departmentSlot' => $departmentSlot,
            'rooms' => $roomStats,
            'clashes' => $clashes,
            'bookings' => $this->bookingStats($semester),
            'scope' => [
                'department' => $this->deptId ? $departments[$this->deptId] : null,
                'basis' => $this->deptId ? ($allocatedIds ? 'allocated' : 'used') : 'all',
                'rooms' => count($this->denIds),
                'ranked' => $ranked,
                'outside' => $this->deptId ? count(array_filter($this->rows, fn ($r) => ! in_array($r['room'], $this->denIds, true))) : 0,
            ],
            'cancellations' => $this->cancellationStats($semester, $departments),
            'slots' => $this->slots,
            'days' => $days,
        ];
    }

    /** Classrooms vs labs, all slots vs without the first and last slot of the day, over the rooms in scope. */
    private function breakdown(array $days): array
    {
        $bd = CapacityBreakdown::make();
        $slotIds = $this->slots->pluck('id')->all();
        foreach ($this->denIds as $roomId) {
            $type = CapacityBreakdown::type($this->rooms[$roomId]->type ?? null);
            foreach ($days as $day) {
                $open = array_values(array_filter(Breaks::open($day, $slotIds, $this->breaks), fn ($id) => ! isset($this->usedOnly[$day][$id])));
                foreach ($open as $sid) {
                    CapacityBreakdown::add($bd, $type, $roomId, CapacityBreakdown::isEdge($sid, $open), $this->cell($roomId, $day, $sid), 0);
                }
                foreach (array_keys($this->usedOnly[$day] ?? []) as $sid) {
                    if (($v = $this->cell($roomId, $day, $sid)) > 0) {
                        CapacityBreakdown::add($bd, $type, $roomId, true, $v, 0);
                    }
                }
            }
        }
        return CapacityBreakdown::finish($bd);
    }

    /**
     * Day hours (Saturday – Thursday, the six day slots) and evening hours (Friday, plus Friday room-slots
     * after the counting limit where a class is held) counted apart, over the rooms in scope.
     */
    private function shiftParts(array $days): array
    {
        $p = [];
        foreach (['day', 'evening'] as $k) {
            $p[$k] = ['total' => 0, 'used' => 0.0, 'extra' => 0.0, 'days' => [], 'rooms' => count($this->denIds)];
        }
        foreach ($this->denIds as $roomId) {
            foreach ($days as $day) {
                foreach ($this->slots as $s) {
                    if (isset($this->breaks[$day][$s->id])) {
                        continue;
                    }
                    $v = $this->cell($roomId, $day, $s->id);
                    if (isset($this->usedOnly[$day][$s->id])) {
                        if ($v > 0) {
                            $p['evening']['total'] += $v;
                            $p['evening']['used'] += $v;
                            $p['evening']['extra'] += $v;
                        }
                        continue;
                    }
                    $k = $day === 'FRI' ? 'evening' : 'day';
                    $p[$k]['total']++;
                    $p[$k]['used'] += $v;
                    $p[$k]['days'][$day] = true;
                }
            }
        }
        return self::finishParts($p);
    }

    /** Rounds the shift parts and works out idle and slots per day. */
    public static function finishParts(array $p): array
    {
        foreach ($p as $k => $x) {
            $nDays = count($x['days']);
            $base = $x['total'] - $x['extra'];
            $p[$k] = [
                'total' => (int) round($x['total']),
                'used' => (int) round($x['used']),
                // idle from the rounded figures, so total = used + idle on screen (half-slot labs)
                'idle' => (int) round($x['total']) - (int) round($x['used']),
                'extra' => (int) round($x['extra']),
                'days' => $nDays,
                'rooms' => $x['rooms'],
                'slots_per_day' => $nDays && $x['rooms'] ? (int) round($base / ($nDays * $x['rooms'])) : 0,
            ];
        }
        return $p;
    }

    public static function level(float $pct): string
    {
        return $pct >= \App\Support\Heat::HIGH ? 'High' : ($pct >= \App\Support\Heat::MEDIUM ? 'Medium' : ($pct > 0 ? 'Low' : 'Idle'));
    }

    // ---------------------------------------------------------------- preparation

    private function prepare(Collection $classes): void
    {
        $this->models = [];
        $this->rows = [];
        $this->occ = [];
        $this->cellOcc = [];

        foreach ($classes as $c) {
            $start = Time::toMinutes($c->start_time);
            $end = Time::toMinutes($c->end_time);
            $slotIds = [];
            foreach ($this->slots as $s) {
                if (! isset($this->breaks[$c->day][$s->id]) && $this->availability->occupies($start, $end, $s)) {
                    $slotIds[] = $s->id;
                }
            }
            $row = [
                'id' => $c->id,
                'room' => $c->room_id,
                'dept' => $c->department_id,
                'day' => $c->day,
                'start' => $start,
                'end' => $end,
                'dur' => max(0, $end - $start),
                'week' => $c->week_pattern,
                'w' => $c->week_pattern === 'all' ? 1.0 : 0.5,
                'course' => $c->course_code,
                'section' => (string) $c->section,
                'faculty' => (string) $c->faculty,
                'type' => $c->class_type,
                'slots' => $slotIds,
            ];
            $this->rows[$c->id] = $row;
            $this->models[$c->id] = $c;
            foreach ($slotIds as $sid) {
                $this->occ[$row['room']][$row['day']][$sid][$row['dept']] = ($this->occ[$row['room']][$row['day']][$sid][$row['dept']] ?? 0) + $row['w'];
            }
        }

        foreach ($this->occ as $roomId => $byDay) {
            foreach ($byDay as $day => $bySlot) {
                foreach ($bySlot as $sid => $byDept) {
                    $this->cellOcc[$roomId][$day][$sid] = min(1.0, array_sum($byDept));
                }
            }
        }
    }

    private function cell(int $roomId, string $day, int $slotId, ?int $deptId = null): float
    {
        if ($deptId !== null) {
            return min(1.0, $this->occ[$roomId][$day][$slotId][$deptId] ?? 0);
        }
        return $this->cellOcc[$roomId][$day][$slotId] ?? 0.0;
    }

    /** Sum of occupied cells, optionally restricted to some rooms / days / slots. */
    private function sumCells(?array $roomIds = null, ?array $days = null, ?array $slotIds = null): float
    {
        $roomSet = $roomIds !== null ? array_flip($roomIds) : null;
        $daySet = $days !== null ? array_flip($days) : null;
        $slotSet = $slotIds !== null ? array_flip($slotIds) : null;
        $sum = 0.0;
        foreach ($this->cellOcc as $roomId => $byDay) {
            if ($roomSet !== null && ! isset($roomSet[$roomId])) {
                continue;
            }
            foreach ($byDay as $day => $bySlot) {
                if ($daySet !== null && ! isset($daySet[$day])) {
                    continue;
                }
                foreach ($bySlot as $sid => $v) {
                    if ($slotSet === null || isset($slotSet[$sid])) {
                        $sum += $v;
                    }
                }
            }
        }
        return $sum;
    }

    /** Room-slots per room over the days, breaks left out. */
    private function openCells(array $days, ?array $slotIds = null): int
    {
        $ids = $slotIds ?? $this->slots->pluck('id')->all();
        $n = 0;
        foreach ($days as $d) {
            $n += count(array_filter(Breaks::open($d, $ids, $this->breaks), fn ($id) => ! isset($this->usedOnly[$d][$id])));
        }
        return $n;
    }

    /** Used Friday cells after the evening counting limit: they count as room-slots only because a class is there. */
    private function usedOnlySum(?array $roomIds = null, ?array $days = null, ?array $slotIds = null): float
    {
        $roomSet = $roomIds !== null ? array_flip($roomIds) : null;
        $daySet = $days !== null ? array_flip($days) : null;
        $slotSet = $slotIds !== null ? array_flip($slotIds) : null;
        $sum = 0.0;
        foreach ($this->cellOcc as $roomId => $byDay) {
            if ($roomSet !== null && ! isset($roomSet[$roomId])) {
                continue;
            }
            foreach ($byDay as $day => $bySlot) {
                if (($daySet !== null && ! isset($daySet[$day])) || empty($this->usedOnly[$day])) {
                    continue;
                }
                foreach ($bySlot as $sid => $v) {
                    if (isset($this->usedOnly[$day][$sid]) && ($slotSet === null || isset($slotSet[$sid]))) {
                        $sum += $v;
                    }
                }
            }
        }
        return $sum;
    }

    // ---------------------------------------------------------------- time analysis

    private function heatmap(array $days, ?array $hours = null): array
    {
        $rooms = max(1, count($this->denIds));
        $occ = [];
        $inUse = [];
        foreach ($this->cellOcc as $byDay) {
            foreach ($byDay as $day => $bySlot) {
                foreach ($bySlot as $sid => $v) {
                    $occ[$day][$sid] = ($occ[$day][$sid] ?? 0) + $v;
                    $inUse[$day][$sid] = ($inUse[$day][$sid] ?? 0) + 1;
                }
            }
        }
        $cells = [];
        $max = 0;
        foreach ($days as $day) {
            foreach ($this->slots as $s) {
                if (isset($this->closed[$day][$s->id])) {
                    $cells[$day][$s->id] = [
                        'off' => true, 'closed' => $this->closed[$day][$s->id], 'day' => $day, 'slot' => $s->label, 'slot_range' => $s->range(),
                        'occupied' => 0, 'rooms_in_use' => 0, 'free' => 0, 'pct' => 0, 'level' => 'Idle',
                    ];
                    continue;
                }
                if (isset($this->breaks[$day][$s->id])) {
                    $cells[$day][$s->id] = [
                        'day' => $day, 'slot' => $s->label, 'slot_range' => $s->range(), 'break' => $this->breaks[$day][$s->id],
                        'occupied' => 0, 'rooms_in_use' => 0, 'free' => 0, 'pct' => 0, 'level' => 'Break',
                    ];
                    continue;
                }
                $o = $occ[$day][$s->id] ?? 0;
                if (isset($this->usedOnly[$day][$s->id]) && $o <= 0) {
                    $cells[$day][$s->id] = [
                        'off' => true, 'after' => true, 'day' => $day, 'slot' => $s->label, 'slot_range' => $s->range(),
                        'occupied' => 0, 'rooms_in_use' => 0, 'free' => 0, 'pct' => 0, 'level' => 'Idle',
                    ];
                    continue;
                }
                $pct = round($o / $rooms * 100, 1);
                $max = max($max, $pct);
                $cells[$day][$s->id] = [
                    'off' => $hours !== null && ! isset($hours[$day][$s->id]),
                    'day' => $day,
                    'slot' => $s->label,
                    'slot_range' => $s->range(),
                    'occupied' => round($o, 1),
                    'rooms_in_use' => $inUse[$day][$s->id] ?? 0,
                    'free' => (int) max(0, round($rooms - $o)),
                    'pct' => $pct,
                    'level' => self::level($pct),
                ];
            }
        }
        return ['cells' => $cells, 'max' => $max];
    }

    private function slotTotals(array $days): array
    {
        $classesPerSlot = [];
        foreach ($this->rows as $r) {
            foreach ($r['slots'] as $sid) {
                $classesPerSlot[$sid] = ($classesPerSlot[$sid] ?? 0) + 1;
            }
        }
        $out = [];
        foreach ($this->slots as $s) {
            $den = max(1, count($this->denIds) * $this->openCells($days, [$s->id]) + $this->usedOnlySum(null, null, [$s->id]));
            $occ = $this->sumCells(null, null, [$s->id]);
            $pct = round($occ / $den * 100, 1);
            $out[] = [
                'id' => $s->id,
                'label' => $s->label,
                'range' => $s->range(),
                'shift' => $s->shift,
                'classes' => $classesPerSlot[$s->id] ?? 0,
                'occupied' => round($occ, 1),
                'pct' => $pct,
                'level' => self::level($pct),
            ];
        }
        return $out;
    }

    private function dayTotals(array $days): array
    {
        $count = array_count_values(array_column($this->rows, 'day'));
        $out = [];
        foreach ($days as $d) {
            $den = max(1, count($this->denIds) * $this->openCells([$d]) + $this->usedOnlySum(null, [$d]));
            $occ = $this->sumCells(null, [$d]);
            $pct = round($occ / $den * 100, 1);
            $out[] = [
                'day' => $d,
                'name' => Days::name($d),
                'classes' => $count[$d] ?? 0,
                'occupied' => round($occ, 1),
                'pct' => $pct,
                'level' => self::level($pct),
            ];
        }
        return $out;
    }

    /** Number of classes running in each clock hour (08:00 – 21:00), per day. */
    private function hourly(array $days): array
    {
        $hours = range(8, 21);
        $matrix = array_fill_keys($days, array_fill_keys($hours, 0));
        foreach ($this->rows as $r) {
            foreach ($hours as $h) {
                $ov = min($r['end'], ($h + 1) * 60) - max($r['start'], $h * 60);
                if ($ov >= 20) {
                    $matrix[$r['day']][$h] += $r['w'];
                }
            }
        }
        $totals = [];
        foreach ($hours as $h) {
            $totals[$h] = array_sum(array_column($matrix, $h));
        }
        return ['hours' => $hours, 'matrix' => $matrix, 'totals' => $totals];
    }

    // ---------------------------------------------------------------- space analysis

    private function buildingStats(array $days): array
    {
        $classesPerRoom = array_count_values(array_column($this->rows, 'room'));
        $out = [];
        foreach (RoomCode::BUILDINGS as $code => $label) {
            $rooms = $this->scopeRooms->where('building', $code);
            if ($rooms->isEmpty()) {
                continue;
            }
            $ids = $rooms->keys()->all();
            $denIds = array_values(array_intersect($ids, $this->denIds)) ?: $ids;
            $den = max(1, count($denIds) * $this->openCells($days) + $this->usedOnlySum($ids));
            $occ = $this->sumCells($ids);
            $pct = round($occ / $den * 100, 1);
            $out[] = [
                'code' => $code,
                'label' => $label,
                'rooms' => count($denIds),
                'labs' => $rooms->where('type', 'lab')->count(),
                'seats' => $rooms->sum('capacity'),
                'classes' => array_sum(array_map(fn ($id) => $classesPerRoom[$id] ?? 0, $ids)),
                'occupied' => round($occ),
                'free' => (int) max(0, round($den - $occ)),
                'pct' => $pct,
                'level' => self::level($pct),
            ];
        }
        return $out;
    }

    private function buildingSlot(array $days): array
    {
        $out = [];
        foreach (RoomCode::BUILDINGS as $code => $label) {
            $ids = $this->scopeRooms->where('building', $code)->keys()->all();
            if (! $ids) {
                continue;
            }
            $den = count(array_intersect($ids, $this->denIds)) ?: count($ids);
            foreach ($this->slots as $s) {
                $out[$code][$s->id] = round($this->sumCells($ids, null, [$s->id]) / max(1, $den * $this->openCells($days, [$s->id]) + $this->usedOnlySum($ids, null, [$s->id])) * 100, 1);
            }
        }
        return $out;
    }

    private function roomStats(array $days): Collection
    {
        $den = max(1, $this->openCells($days));
        $occByRoom = [];
        foreach ($this->cellOcc as $roomId => $byDay) {
            foreach ($byDay as $bySlot) {
                $occByRoom[$roomId] = ($occByRoom[$roomId] ?? 0) + array_sum($bySlot);
            }
        }
        $agg = [];
        foreach ($this->rows as $r) {
            $a = &$agg[$r['room']];
            $a['classes'] = ($a['classes'] ?? 0) + 1;
            $a['minutes'] = ($a['minutes'] ?? 0) + $r['dur'] * $r['w'];
            $a['depts'][$r['dept']] = ($a['depts'][$r['dept']] ?? 0) + 1;
            unset($a);
        }

        return $this->scopeRooms->map(function (Room $room) use ($den, $occByRoom, $agg) {
            $a = $agg[$room->id] ?? ['classes' => 0, 'minutes' => 0, 'depts' => []];
            arsort($a['depts']);
            $occ = $occByRoom[$room->id] ?? 0;
            return [
                'room' => $room,
                'classes' => $a['classes'],
                'hours' => round($a['minutes'] / 60, 1),
                'occupied' => round($occ, 1),
                'pct' => round($occ / max(1, $den + $this->usedOnlySum([$room->id])) * 100, 1),
                'top_department_id' => array_key_first($a['depts']),
                'departments' => count($a['depts']),
            ];
        })->sortByDesc('pct')->values();
    }

    // ---------------------------------------------------------------- department analysis

    /** @return array<int, array{0:string,1:int[]}> */
    private function shiftWindow(string $shift): array
    {
        static $cache = [];
        $key = $shift.'|'.$this->slots->pluck('id')->implode(',').'|'.json_encode($this->breaks).'|'.json_encode($this->usedOnly);
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        $daySlots = $this->slots->where('shift', 'day')->pluck('id')->all();
        $eveSlots = $this->slots->where('shift', 'evening')->pluck('id')->all();
        $allSlots = $this->slots->pluck('id')->all();
        $weekdays = array_values(array_diff(Days::codes(), ['FRI']));
        // Sat–Thu: the shift's own slots (evening = from 5:30 PM); Friday (evening shift): every slot but the Jumu'ah break
        // evening programmes teach one day a week (Friday); Sat–Thu after 5:20 PM is a break-like cell, not counted
        $window = $shift === 'evening'
            ? [['FRI', $allSlots]]
            : array_map(fn ($d) => [$d, $daySlots], $weekdays);
        $window = array_map(fn ($w) => [$w[0], array_values(array_filter(Breaks::open($w[0], $w[1], $this->breaks), fn ($id) => ! isset($this->usedOnly[$w[0]][$id])))], $window);
        return $cache[$key] = $window;
    }

    private function departmentStats(Semester $semester, Collection $departments, array $clashes): Collection
    {
        $allocations = RoomAllocation::where('semester_id', $semester->id)
            ->whereNotNull('department_id')
            ->whereIn('room_id', $this->rooms->keys())
            ->get(['room_id', 'shift', 'department_id'])->groupBy('department_id');

        $clashByDept = [];
        foreach ($clashes['room'] as $c) {
            foreach ([$c['a']->department_id, $c['b']->department_id] as $d) {
                $clashByDept[$d] = ($clashByDept[$d] ?? 0) + 1;
            }
        }

        $byDept = [];
        foreach ($this->rows as $r) {
            $byDept[$r['dept']][] = $r;
        }

        $rows = $departments->map(function (Department $d) use ($allocations, $clashByDept, $byDept) {
            $classes = $byDept[$d->id] ?? [];
            $n = count($classes);
            $allocs = $allocations->get($d->id, collect());
            $allocRoomSet = array_flip($allocs->pluck('room_id')->unique()->all());

            $windowCells = 0;
            $ownUsed = 0.0;
            $anyUsed = 0.0;
            $idleBy = ['day' => [], 'slot' => []]; // where the idle room-slots are: [key => [idle, total]]
            $bd = CapacityBreakdown::make();
            foreach ($allocs as $a) {
                $type = CapacityBreakdown::type($this->rooms[$a->room_id]->type ?? null);
                foreach ($this->shiftWindow($a->shift) as [$day, $slotIds]) {
                    foreach ($slotIds as $sid) {
                        $windowCells++;
                        $own = $this->cell($a->room_id, $day, $sid, $d->id);
                        $ownUsed += $own;
                        $any = $this->cell($a->room_id, $day, $sid);
                        $anyUsed += $any;
                        CapacityBreakdown::add($bd, $type, $a->room_id, CapacityBreakdown::isEdge($sid, $slotIds), $own, max(0, $any - $own));
                        foreach (['day' => $day, 'slot' => $sid] as $k => $key) {
                            $idleBy[$k][$key][0] = ($idleBy[$k][$key][0] ?? 0) + (1 - $any);
                            $idleBy[$k][$key][1] = ($idleBy[$k][$key][1] ?? 0) + 1;
                        }
                    }
                }
                // Friday after the counting limit in an evening room: counted only where a class is held (never idle)
                if ($a->shift === 'evening') {
                    foreach ($this->usedOnly as $day => $ids) {
                        foreach (array_keys($ids) as $sid) {
                            $any = $this->cell($a->room_id, $day, $sid);
                            if ($any <= 0) {
                                continue;
                            }
                            $own = $this->cell($a->room_id, $day, $sid, $d->id);
                            $windowCells += $any;
                            $ownUsed += $own;
                            $anyUsed += $any;
                            CapacityBreakdown::add($bd, $type, $a->room_id, true, $own, max(0, $any - $own));
                        }
                    }
                }
            }
            $allocUtil = $windowCells ? round($ownUsed / $windowCells * 100, 1) : null;
            $inOwnCount = count(array_filter($classes, fn ($r) => isset($allocRoomSet[$r['room']])));
            $inOwn = $n ? round($inOwnCount / $n * 100, 1) : null;
            $clashCount = (int) ($clashByDept[$d->id] ?? 0);
            $clashRate = $n ? min(1, $clashCount / $n) : 0;
            $score = $n ? round(0.6 * ($allocUtil ?? 0) + 0.25 * ($inOwn ?? 0) + 0.15 * (1 - $clashRate) * 100, 1) : null;

            $bySlot = [];
            $byDay = array_fill_keys(Days::codes(), 0);
            $sections = [];
            $courses = [];
            $faculty = [];
            $roomsUsed = [];
            $minutes = 0;
            foreach ($classes as $r) {
                foreach ($r['slots'] as $sid) {
                    $bySlot[$sid] = ($bySlot[$sid] ?? 0) + 1;
                }
                $byDay[$r['day']]++;
                $sections[$r['course'].'|'.$r['section']] = true;
                $courses[$r['course']] = true;
                if ($r['faculty'] !== '') {
                    $faculty[$r['faculty']] = true;
                }
                $roomsUsed[$r['room']] = true;
                $minutes += $r['dur'] * $r['w'];
            }
            // ---- slot / day profile: which slots this department uses most and least
            $candidate = $d->shift === 'day' ? $this->slots->where('shift', 'day') : $this->slots;
            $candDays = $d->shift === 'day' ? array_values(array_diff(Days::codes(), ['FRI'])) : Days::codes();
            $profile = $candidate->map(fn ($s) => ['id' => $s->id, 'label' => $s->label, 'range' => $s->range(), 'n' => $bySlot[$s->id] ?? 0])->values();
            $peakSlot = $n ? $profile->sortByDesc('n')->first() : null;
            $used = $profile->where('n', '>', 0);
            $lowSlot = $used->count() > 1 ? $used->sortBy('n')->first() : null;
            $idleSlots = $n ? $profile->where('n', 0)->pluck('label')->values()->all() : [];
            $dayProfile = collect($candDays)->map(fn ($day) => ['day' => $day, 'n' => $byDay[$day] ?? 0]);
            $peakDay = $n ? $dayProfile->sortByDesc('n')->first() : null;
            $quietDay = $n ? $dayProfile->sortBy('n')->first() : null;

            // time of day, class length, lab share, faculty load, day x slot matrix
            $tod = ['morning' => 0, 'afternoon' => 0, 'evening' => 0];
            $labs = 0;
            $facLoad = [];
            $roomLoad = [];
            $matrix = [];
            foreach ($classes as $r) {
                $tod[$r['start'] < 720 ? 'morning' : ($r['start'] < 1020 ? 'afternoon' : 'evening')]++;
                $labs += $r['type'] === 'lab' ? 1 : 0;
                if ($r['faculty'] !== '') {
                    $facLoad[$r['faculty']] = ($facLoad[$r['faculty']] ?? 0) + 1;
                }
                $roomLoad[$r['room']] = ($roomLoad[$r['room']] ?? 0) + 1;
                foreach ($r['slots'] as $sid) {
                    $matrix[$r['day']][$sid] = ($matrix[$r['day']][$sid] ?? 0) + 1;
                }
            }
            arsort($facLoad);
            arsort($roomLoad);
            $activeDays = count(array_filter($byDay));

            return [
                'department' => $d,
                'classes' => $n,
                'sections' => count($sections),
                'courses' => count($courses),
                'faculty' => count($faculty),
                'hours' => round($minutes / 60, 1),
                'rooms_used' => count($roomsUsed),
                'allocated_rooms' => count($allocRoomSet),
                'window_cells' => (int) round($windowCells),
                'alloc_util' => $allocUtil,
                'idle_allocated' => $windowCells ? (int) round($windowCells - $anyUsed) : 0,
                'own_used' => round($ownUsed, 1),
                'idle_by_day' => $idleBy['day'],
                'breakdown' => CapacityBreakdown::finish($bd),
                'idle_by_slot' => $idleBy['slot'],
                'other_used' => round(max(0, $anyUsed - $ownUsed), 1),
                'in_own_rooms' => $inOwn,
                'outside_own' => $n - $inOwnCount,
                'clashes' => $clashCount,
                'score' => $score,
                'peak_slot' => $peakSlot['label'] ?? null,
                'peak' => $peakSlot,
                'low' => $lowSlot,
                'idle_slots' => $idleSlots,
                'peak_share' => $n && $peakSlot ? round($peakSlot['n'] / max(1, array_sum($bySlot)) * 100, 1) : null,
                'peak_day' => $peakDay,
                'quiet_day' => $quietDay,
                'by_slot' => $bySlot,
                'tod' => array_map(fn ($v) => $n ? (int) round($v / $n * 100) : 0, $tod),
                'lab_share' => $n ? (int) round($labs / $n * 100) : 0,
                'avg_minutes' => $n ? (int) round(array_sum(array_column($classes, 'dur')) / $n) : 0,
                'per_day' => $activeDays ? round($n / $activeDays, 1) : 0,
                'active_days' => $activeDays,
                'faculty_load' => array_slice($facLoad, 0, 6, true),
                'room_load' => collect(array_slice($roomLoad, 0, 6, true))->mapWithKeys(fn ($v, $k) => [(($this->rooms[$k] ?? null)?->label() ?? (string) $k) => $v])->all(),
                'matrix' => $matrix,
                'by_day' => $byDay,
            ];
        })->filter(fn ($r) => $r['classes'] > 0 || $r['allocated_rooms'] > 0);

        // rank by score, then list departments alphabetically (the rank stays in each row)
        return $rows->sortByDesc(fn ($r) => $r['score'] ?? -1)->values()
            ->map(function ($r, $i) {
                $r['rank'] = $r['score'] !== null ? $i + 1 : null;
                return $r;
            })
            ->sortBy(fn ($r) => $r['department']->code, SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** Cancelled classes this semester: by department, reason, slot and weekday. */
    private function cancellationStats(Semester $semester, Collection $departments): array
    {
        $list = \App\Models\ClassCancellation::with('classSchedule')
            ->where('semester_id', $semester->id)->whereIn('room_id', $this->rooms->keys())
            ->when($this->deptId, fn ($q, $d) => $q->where('department_id', $d))->get();
        $bySlot = [];
        $byDay = [];
        foreach ($list as $x) {
            $c = $x->classSchedule;
            if (! $c) {
                continue;
            }
            foreach ($this->slots as $s) {
                if ($this->availability->occupies($c->startMinutes(), $c->endMinutes(), $s)) {
                    $bySlot[$s->id] = ($bySlot[$s->id] ?? 0) + 1;
                }
            }
            $byDay[$c->day] = ($byDay[$c->day] ?? 0) + 1;
        }
        $weekly = collect($this->rows)->groupBy('dept')->map->count();
        // teaching weeks elapsed so far, used as the base for a cancellation rate
        $until = now()->lt($semester->end_date) ? now() : \Carbon\Carbon::parse($semester->end_date);
        $weeks = now()->lt($semester->start_date) ? 1 : max(1, $semester->weekNumber($until));

        return [
            'total' => $list->count(),
            'hours_freed' => round($list->sum(fn ($x) => $x->classSchedule?->durationMinutes() ?? 0) / 60, 1),
            'by_reason' => $list->groupBy('reason')->map->count()->sortDesc()->all(),
            'by_slot' => $bySlot,
            'by_day' => $byDay,
            'weeks' => $weeks,
            'departments' => $list->groupBy('department_id')->map(fn ($g, $id) => [
                'department' => $departments[$id] ?? null,
                'count' => $g->count(),
                'rate' => ($weekly[$id] ?? 0) ? round($g->count() / ($weekly[$id] * $weeks) * 100, 2) : null,
            ])->filter(fn ($r) => $r['department'])->sortBy(fn ($r) => $r['department']->code, SORT_NATURAL | SORT_FLAG_CASE)->values(),
        ];
    }

    /** classes per slot per department */
    private function departmentSlot(Collection $departments): array
    {
        $counts = [];
        foreach ($this->rows as $r) {
            foreach ($r['slots'] as $sid) {
                $counts[$r['dept']][$sid] = ($counts[$r['dept']][$sid] ?? 0) + 1;
            }
        }
        $out = [];
        foreach ($departments as $d) {
            if (! isset($counts[$d->id])) {
                continue;
            }
            $out[] = [
                'code' => $d->code,
                'color' => $d->color,
                'data' => $this->slots->map(fn ($s) => $counts[$d->id][$s->id] ?? 0)->all(),
            ];
        }
        return $out;
    }

    // ---------------------------------------------------------------- data quality

    private function clashes(): array
    {
        $room = [];
        $faculty = [];
        $byDay = [];
        foreach ($this->rows as $r) {
            $byDay[$r['day']][] = $r;
        }
        foreach ($byDay as $day => $list) {
            usort($list, fn ($x, $y) => $x['start'] <=> $y['start']);
            $n = count($list);
            for ($i = 0; $i < $n; $i++) {
                $a = $list[$i];
                for ($j = $i + 1; $j < $n; $j++) {
                    $b = $list[$j];
                    if ($b['start'] >= $a['end']) {
                        break;
                    }
                    if (! ($a['week'] === 'all' || $b['week'] === 'all' || $a['week'] === $b['week'])) {
                        continue;
                    }
                    if ($a['room'] === $b['room']) {
                        $room[] = ['a' => $this->models[$a['id']], 'b' => $this->models[$b['id']], 'room' => $this->rooms[$a['room']] ?? null, 'day' => $day];
                    } elseif ($a['faculty'] !== '' && $a['faculty'] === $b['faculty'] && $a['dept'] === $b['dept']) {
                        $faculty[] = ['a' => $this->models[$a['id']], 'b' => $this->models[$b['id']], 'day' => $day];
                    }
                }
            }
        }
        return ['room' => $room, 'faculty' => $faculty];
    }

    private function bookingStats(Semester $semester): array
    {
        $b = Booking::with('department')->where('semester_id', $semester->id)
            ->when($this->deptId, fn ($q, $d) => $q->where('department_id', $d))->get();
        return [
            'total' => $b->count(),
            'by_status' => $b->groupBy('status')->map->count()->all(),
            'by_purpose' => $b->groupBy('purpose')->map->count()->sortDesc()->all(),
            'by_department' => $b->groupBy(fn ($x) => $x->department?->code ?? '—')->map->count()->sortDesc()->all(),
            'approved_hours' => round($b->where('status', 'approved')->sum(fn ($x) => $x->endMinutes() - $x->startMinutes()) / 60, 1),
        ];
    }
}
