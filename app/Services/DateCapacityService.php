<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\ClassCancellation;
use App\Models\ClassSchedule;
use App\Models\Department;
use App\Models\ExamSchedule;
use App\Models\RoomAllocation;
use App\Models\Semester;
use App\Models\TimeSlot;
use App\Support\Breaks;
use App\Support\CapacityBreakdown;
use App\Support\Days;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * Room use on real calendar dates (not the typical week): for every date in a range, the classes of
 * that weekday in that week's odd/even parity, minus classes cancelled for the date, plus approved
 * bookings and exams. Each room-slot is either used or idle.
 */
class DateCapacityService
{
    public const MAX_DAYS = 184;

    public function __construct(private AvailabilityService $availability) {}

    /**
     * @param  array{department_id?:int|null,building?:string|null,type?:string|null,shift?:string|null}  $filters
     */
    public function build(Semester $semester, Carbon $from, Carbon $to, array $filters = []): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diffInDays($to) >= self::MAX_DAYS) {
            $to = $from->copy()->addDays(self::MAX_DAYS - 1);
        }

        $slots = Breaks::slotsFor($filters['shift'] ?? null);
        $closed = Breaks::closedFor($slots, $filters['shift'] ?? null);
        $rooms = $this->availability->rooms($filters + ['in_capacity' => true])->keyBy('id');
        $deptId = ! empty($filters['department_id']) ? (int) $filters['department_id'] : null;
        $departments = Department::orderBy('code')->get()->keyBy('id');

        $roomIds = $rooms->keys()->all();
        $classes = ClassSchedule::where('semester_id', $semester->id)->whereIn('room_id', $roomIds)->get()->groupBy('day');
        $range = [$from->toDateString(), $to->toDateString()];
        $cancelled = ClassCancellation::whereBetween('date', $range)->get(['date', 'class_schedule_id'])
            ->groupBy(fn ($x) => Carbon::parse($x->date)->toDateString())
            ->map(fn ($g) => $g->pluck('class_schedule_id')->flip()->all());
        $bookings = Booking::whereBetween('date', $range)->where('status', 'approved')->whereIn('room_id', $roomIds)->get()
            ->groupBy(fn ($b) => Carbon::parse($b->date)->toDateString());
        $exams = ExamSchedule::whereBetween('date', $range)->whereIn('room_id', $roomIds)->get()
            ->groupBy(fn ($x) => Carbon::parse($x->date)->toDateString());

        $allocations = RoomAllocation::where('semester_id', $semester->id)->whereNotNull('department_id')
            ->whereIn('room_id', $roomIds)->get(['room_id', 'shift', 'department_id']);
        $daySlotIds = $slots->where('shift', 'day')->pluck('id')->all();
        $eveSlotIds = $slots->where('shift', 'evening')->pluck('id')->all();
        $allSlotIds = $slots->pluck('id')->all();
        // Sat–Thu after 5:20 PM is left out like a break: evening programmes teach only on Friday
        $breaks = \App\Support\Hours::withNotCounted(Breaks::merge(Breaks::map($slots), $closed), $slots);
        // Friday slots after the evening counting limit count only where something is held, never as idle
        $usedOnly = [];
        foreach (Days::codes() as $d) {
            foreach ($slots as $s) {
                if (\App\Support\Hours::usedOnly($d, $s) && ! isset($breaks[$d][$s->id])) {
                    $usedOnly[$d][$s->id] = true;
                }
            }
        }
        $occ = [];
        $window = function (string $shift, string $day, ?int $roomId = null) use (&$occ, $allSlotIds, $eveSlotIds, $daySlotIds, $breaks, $usedOnly) {
            $ids = $day === 'FRI'
                ? ($shift === 'evening' ? $allSlotIds : [])
                : ($shift === 'evening' ? $eveSlotIds : $daySlotIds);
            // used-only cells (Friday after the evening counting limit) count only when used
            return array_values(array_filter(Breaks::open($day, $ids, $breaks),
                fn ($sid) => ! isset($usedOnly[$day][$sid]) || ($roomId !== null && ! empty($occ[$roomId][$sid]))));
        };

        // rooms counted for the scope: the department's allocated rooms, else every room
        $scopeAllocs = $deptId ? $allocations->where('department_id', $deptId) : collect();
        $scopeRoomIds = $deptId ? $scopeAllocs->pluck('room_id')->unique()->values()->all() : $roomIds;

        $dates = [];
        $cells = [];
        $deptAgg = [];   // deptId => [window, own, other]
        $totals = ['total' => 0, 'own' => 0, 'other' => 0, 'classes' => 0, 'cancelled' => 0, 'bookings' => 0, 'exams' => 0];
        $max = 0;
        $scopeBd = CapacityBreakdown::make();
        $parts = [];
        foreach (['day', 'evening'] as $k) {
            $parts[$k] = ['total' => 0, 'used' => 0.0, 'extra' => 0.0, 'days' => [], 'rooms' => count($scopeRoomIds)];
        }

        foreach (CarbonPeriod::create($from, $to) as $date) {
            $ds = $date->toDateString();
            $day = Days::fromDate($date);
            $parity = $semester->weekParity($date);
            $off = $cancelled[$ds] ?? [];
            $inTerm = $semester->contains($date);

            // occ[roomId][slotId] = [deptId => true]
            $occ = [];
            $mark = function ($roomId, $deptOf, $start, $end) use (&$occ, $slots, $breaks, $day) {
                foreach ($slots as $s) {
                    if (! isset($breaks[$day][$s->id]) && $this->availability->occupies($start, $end, $s)) {
                        $occ[$roomId][$s->id][$deptOf] = true;
                    }
                }
            };
            $nClasses = 0;
            $nCancelled = 0;
            if ($inTerm) {
                foreach ($classes[$day] ?? [] as $c) {
                    if (! $c->runsInWeek($parity)) {
                        continue;
                    }
                    if (isset($off[$c->id])) {
                        $nCancelled += (! $deptId || $c->department_id === $deptId) ? 1 : 0;
                        continue;
                    }
                    $nClasses += (! $deptId || $c->department_id === $deptId) ? 1 : 0;
                    $mark($c->room_id, $c->department_id, $c->startMinutes(), $c->endMinutes());
                }
            }
            $nBookings = 0;
            foreach ($bookings[$ds] ?? [] as $b) {
                $nBookings += (! $deptId || $b->department_id === $deptId) ? 1 : 0;
                $mark($b->room_id, $b->department_id, $b->startMinutes(), $b->endMinutes());
            }
            $nExams = 0;
            foreach ($exams[$ds] ?? [] as $x) {
                $nExams += (! $deptId || $x->department_id === $deptId) ? 1 : 0;
                $mark($x->room_id, $x->department_id, $x->startMinutes(), $x->endMinutes());
            }

            // per-department window (allocated rooms × that department's shift hours on this weekday)
            foreach ($allocations as $a) {
                $win = $window($a->shift, $day, $a->room_id);
                $type = CapacityBreakdown::type($rooms[$a->room_id]->type ?? null);
                foreach ($win as $sid) {
                    $used = $occ[$a->room_id][$sid] ?? [];
                    $own = isset($used[$a->department_id]);
                    $agg = &$deptAgg[$a->department_id];
                    $agg = $agg ?? ['window' => 0, 'own' => 0, 'other' => 0, 'bd' => CapacityBreakdown::make()];
                    $agg['window']++;
                    $agg['own'] += $own ? 1 : 0;
                    $agg['other'] += ! $own && $used ? 1 : 0;
                    CapacityBreakdown::add($agg['bd'], $type, $a->room_id, CapacityBreakdown::isEdge($sid, $win), $own ? 1 : 0, ! $own && $used ? 1 : 0);
                    unset($agg);
                }
            }
            if (! $deptId) {
                $open = array_values(array_filter(Breaks::open($day, $allSlotIds, $breaks), fn ($sid) => ! isset($usedOnly[$day][$sid])));
                foreach ($scopeRoomIds as $r) {
                    $type = CapacityBreakdown::type($rooms[$r]->type ?? null);
                    $part = $day === 'FRI' ? 'evening' : 'day';
                    foreach ($open as $sid) {
                        CapacityBreakdown::add($scopeBd, $type, $r, CapacityBreakdown::isEdge($sid, $open), empty($occ[$r][$sid]) ? 0 : 1, 0);
                        $parts[$part]['total']++;
                        $parts[$part]['used'] += empty($occ[$r][$sid]) ? 0 : 1;
                        $parts[$part]['days'][$ds] = true;
                    }
                    foreach (array_keys($usedOnly[$day] ?? []) as $sid) {
                        if (! empty($occ[$r][$sid])) {
                            CapacityBreakdown::add($scopeBd, $type, $r, true, 1, 0);
                            $parts['evening']['total']++;
                            $parts['evening']['used']++;
                            $parts['evening']['extra']++;
                        }
                    }
                }
            }

            // the scope's day × slot row
            $row = [];
            $dayTotal = 0;
            $dayOwn = 0;
            $dayOther = 0;
            foreach ($slots as $s) {
                if (isset($closed[$day][$s->id])) {
                    $row[$s->id] = [
                        'off' => true, 'closed' => $closed[$day][$s->id], 'pct' => 0, 'occupied' => 0, 'other' => 0, 'rooms' => 0, 'free' => 0, 'rooms_in_use' => 0,
                        'level' => 'Idle', 'slot_range' => $s->range(),
                    ];
                    continue;
                }
                if (isset($breaks[$day][$s->id])) {
                    $row[$s->id] = [
                        'pct' => 0, 'occupied' => 0, 'other' => 0, 'rooms' => 0, 'free' => 0, 'rooms_in_use' => 0,
                        'level' => 'Break', 'slot_range' => $s->range(), 'break' => $breaks[$day][$s->id],
                    ];
                    continue;
                }
                if ($deptId) {
                    $cellRooms = $scopeAllocs->filter(fn ($a) => in_array($s->id, $window($a->shift, $day, $a->room_id), true))->pluck('room_id')->unique();
                    $n = $cellRooms->count();
                    $own = $cellRooms->filter(fn ($r) => isset($occ[$r][$s->id][$deptId]))->count();
                    $other = $cellRooms->filter(fn ($r) => ! isset($occ[$r][$s->id][$deptId]) && ! empty($occ[$r][$s->id]))->count();
                } else {
                    $own = 0;
                    foreach ($scopeRoomIds as $r) {
                        $own += empty($occ[$r][$s->id]) ? 0 : 1;
                    }
                    // after hours: only the rooms in use count
                    $n = isset($usedOnly[$day][$s->id]) ? $own : count($scopeRoomIds);
                    $other = 0;
                }
                $pct = $n ? round($own / $n * 100, 1) : 0; // a department view: its own classes in its rooms
                $max = max($max, $pct);
                $row[$s->id] = [
                    'off' => $n === 0, // outside the department's hours, or after hours with nothing held
                    'after' => isset($usedOnly[$day][$s->id]),
                    'pct' => $pct, 'occupied' => $own, 'other' => $other, 'rooms' => $n,
                    'free' => $n - $own - $other, 'rooms_in_use' => $own + $other,
                    'level' => AnalyticsService::level($pct), 'slot_range' => $s->range(),
                ];
                $dayTotal += $n;
                $dayOwn += $own;
                $dayOther += $other;
            }
            $cells[$ds] = $row;
            $dates[$ds] = [
                'date' => $date->copy(), 'day' => $day, 'in_term' => $inTerm, 'week' => $semester->weekNumber($date), 'parity' => $parity,
                'total' => $dayTotal, 'own' => $dayOwn, 'other' => $dayOther, 'idle' => $dayTotal - $dayOwn - $dayOther,
                'classes' => $nClasses, 'cancelled' => $nCancelled, 'bookings' => $nBookings, 'exams' => $nExams,
            ];
            $totals['total'] += $dayTotal;
            $totals['own'] += $dayOwn;
            $totals['other'] += $dayOther;
            $totals['classes'] += $nClasses;
            $totals['cancelled'] += $nCancelled;
            $totals['bookings'] += $nBookings;
            $totals['exams'] += $nExams;
        }
        $totals['idle'] = $totals['total'] - $totals['own'] - $totals['other'];

        $deptRows = collect($deptAgg)->map(fn ($a, $id) => [
            'department' => $departments[$id],
            'allocated_rooms' => $allocations->where('department_id', $id)->pluck('room_id')->unique()->count(),
            'window_cells' => $a['window'],
            'own_used' => $a['own'],
            'other_used' => $a['other'],
            'idle_allocated' => $a['window'] - $a['own'] - $a['other'],
            'breakdown' => CapacityBreakdown::finish($a['bd']),
        ])->when($deptId, fn ($c) => $c->filter(fn ($r) => $r['department']->id === $deptId))
            ->sortBy(fn ($r) => $r['department']->code, SORT_NATURAL | SORT_FLAG_CASE)->values();

        return [
            'from' => $from, 'to' => $to,
            'department' => $deptId ? $departments[$deptId] : null,
            'slots' => $slots,
            'dates' => $dates,
            'heatmap' => ['cells' => $cells, 'max' => $max],
            'rooms' => count($scopeRoomIds),
            'totals' => $totals,
            'breakdown' => CapacityBreakdown::finish($scopeBd),
            'shifts' => $deptId ? null : AnalyticsService::finishParts($parts),
            'departments' => $deptRows,
            'outside_term' => collect($dates)->where('in_term', false)->count(),
        ];
    }

    /** The same shape the capacity card and heatmap use for the typical week. */
    public static function asCapacity(array $d): array
    {
        $t = $d['totals'];
        $labels = [];
        foreach ($d['dates'] as $ds => $x) {
            $labels[$ds] = $x['date']->format('D, d M').($x['in_term'] ? '' : ' (no term)');
        }
        return [
            'scope' => ['department' => $d['department'], 'rooms' => $d['rooms'], 'basis' => 'allocated', 'outside' => 0, 'ranked' => 0],
            'departments' => $d['departments'],
            'summary' => [
                'rooms' => $d['rooms'],
                'total_cells' => $t['total'],
                'occupied_cells' => $t['own'] + $t['other'],
                'free_cells' => $t['idle'],
                'breakdown' => $d['breakdown'],
                'shifts' => $d['shifts'] ?? null,
            ],
            'slots' => $d['slots'],
            'heatmap' => $d['heatmap'],
            'days' => array_keys($d['dates']),
            'rowLabels' => $labels,
            'period' => [
                'from' => $d['from'], 'to' => $d['to'], 'days' => count($d['dates']),
                'label' => $d['from']->format('d M Y').($d['from']->eq($d['to']) ? '' : ' – '.$d['to']->format('d M Y')),
            ],
        ];
    }
}
