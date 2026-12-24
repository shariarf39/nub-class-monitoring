<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\ClassCancellation;
use App\Models\ExamSchedule;
use App\Models\ClassSchedule;
use App\Models\Room;
use App\Models\Semester;
use App\Models\TimeSlot;
use App\Support\Days;
use App\Support\Time;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AvailabilityService
{
    /**
     * Classes that take place on a weekday. With a date: only that week's odd/even parity, and
     * classes cancelled for that date are left out (their room is free) unless $withCancelled.
     */
    public function classesOn(Semester $semester, string $day, ?Carbon $date = null, bool $withCancelled = false): Collection
    {
        if ($date && $semester->start_date && $semester->end_date && ! $semester->contains($date)) {
            return collect(); // no routine classes outside the semester
        }
        $parity = $date ? $semester->weekParity($date) : null;
        $cancelled = $date && ! $withCancelled ? $this->cancelledIdsOn($date) : [];

        return ClassSchedule::with(['department', 'room'])
            ->where('semester_id', $semester->id)
            ->where('day', $day)
            ->orderBy('start_time')
            ->get()
            ->filter(fn (ClassSchedule $c) => $c->runsInWeek($parity) && ! isset($cancelled[$c->id]))
            ->values();
    }

    /** Exams held on a date. */
    public function examsOn(Carbon $date): Collection
    {
        return ExamSchedule::with(['department', 'room'])->whereDate('date', $date->toDateString())->orderBy('start_time')->get();
    }

    /** class_schedule_id => cancellation, for one date. */
    public function cancelledIdsOn(Carbon $date): array
    {
        return ClassCancellation::whereDate('date', $date->toDateString())->get()->keyBy('class_schedule_id')->all();
    }

    /** Cancelled classes on a date, with their cancellation attached. */
    public function cancellationsOn(Carbon $date): Collection
    {
        return ClassCancellation::with(['classSchedule.department', 'room', 'canceller'])
            ->whereDate('date', $date->toDateString())->get();
    }

    public function bookingsOn(Carbon $date, array $statuses = ['approved']): Collection
    {
        return Booking::with(['department', 'room'])
            ->whereDate('date', $date->toDateString())
            ->whereIn('status', $statuses)
            ->orderBy('start_time')
            ->get();
    }

    /**
     * Free rooms for a time window.
     *
     * @param  array{building?:string|null,type?:string|null,min_capacity?:int|null,department_id?:int|null}  $filters
     * @return array{free: Collection, busy: Collection}
     */
    public function search(Semester $semester, string $day, int $start, int $end, ?Carbon $date = null, array $filters = []): array
    {
        $rooms = $this->rooms($filters);
        $classes = $this->classesOn($semester, $day, $date)
            ->filter(fn ($c) => Time::overlap($start, $end, $c->startMinutes(), $c->endMinutes()) > 0);
        $bookings = $date
            ? $this->bookingsOn($date, ['approved', 'pending_acad', 'pending_department'])
                ->filter(fn ($b) => Time::overlap($start, $end, $b->startMinutes(), $b->endMinutes()) > 0)
            : collect();

        $exams = $date
            ? $this->examsOn($date)->filter(fn ($x) => Time::overlap($start, $end, $x->startMinutes(), $x->endMinutes()) > 0)
            : collect();

        $byRoomClass = $classes->groupBy('room_id');
        $byRoomBooking = $bookings->groupBy('room_id');
        $byRoomExam = $exams->groupBy('room_id');

        $allocations = $semester->allocations()->with('department')->get()->groupBy('room_id');

        $free = collect();
        $busy = collect();
        foreach ($rooms as $room) {
            $room->setRelation('semesterAllocations', $allocations->get($room->id, collect()));
            $roomClasses = $byRoomClass->get($room->id, collect());
            $approved = $byRoomBooking->get($room->id, collect())->where('status', 'approved');
            $pending = $byRoomBooking->get($room->id, collect())->filter->isPending();
            $roomExams = $byRoomExam->get($room->id, collect());
            if ($roomClasses->isEmpty() && $approved->isEmpty() && $roomExams->isEmpty()) {
                $room->pendingRequests = $pending->count();
                $free->push($room);
            } else {
                $room->occupiedBy = $roomClasses->values();
                $room->bookedBy = $approved->values();
                $room->examBy = $roomExams->values();
                // the free gaps inside the searched time (a room can be busy for part of it only)
                $taken = $roomClasses->map(fn ($c) => [$c->startMinutes(), $c->endMinutes()])
                    ->merge($approved->map(fn ($b) => [$b->startMinutes(), $b->endMinutes()]))
                    ->merge($roomExams->map(fn ($x) => [$x->startMinutes(), $x->endMinutes()]))->all();
                $room->freeGaps = self::gaps($start, $end, $taken);
                $room->freeMinutes = array_sum(array_map(fn ($g) => $g[1] - $g[0], $room->freeGaps));
                $busy->push($room);
            }
        }

        return ['free' => $free, 'busy' => $busy];
    }

    /**
     * Free stretches of at least $min minutes between $start and $end, given busy [start, end] pairs.
     * @return array<int, array{0:int,1:int}>
     */
    public static function gaps(int $start, int $end, array $taken, int $min = 30): array
    {
        usort($taken, fn ($a, $b) => $a[0] <=> $b[0]);
        $gaps = [];
        $at = $start;
        foreach ($taken as [$s, $e]) {
            if ($e <= $at || $s >= $end) {
                continue;
            }
            if ($s - $at >= $min) {
                $gaps[] = [$at, $s];
            }
            $at = max($at, $e);
        }
        if ($end - $at >= $min) {
            $gaps[] = [$at, $end];
        }
        return $gaps;
    }

    public function rooms(array $filters = []): Collection
    {
        return Room::query()
            ->where('is_active', true)
            ->when($filters['building'] ?? null, fn ($q, $b) => $q->where('building', $b))
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($filters['min_capacity'] ?? null, fn ($q, $c) => $q->where('capacity', '>=', $c))
            ->when($filters['in_capacity'] ?? false, fn ($q) => $q->where('in_capacity', true))
            ->orderByRaw("FIELD(building, 'MB', 'TB', 'BASEMENT')")
            ->orderBy('floor')->orderBy('number')
            ->get();
    }

    /**
     * Timetable grid for one day: rooms × standard slots.
     * Returns [rooms, slots, cells[roomId][slotId] => list of items].
     */
    public function dayGrid(Semester $semester, string $day, ?Carbon $date = null, array $filters = []): array
    {
        // "Evening" on a Friday is the whole day (evening programmes teach all Friday)
        $shift = $filters['shift'] ?? null;
        $slots = TimeSlot::ordered($shift === 'evening' && $day === 'FRI' ? null : $shift);
        $rooms = $this->rooms($filters);
        $classes = $this->classesOn($semester, $day, $date);
        if (! empty($filters['department_id'])) {
            $classes = $classes->where('department_id', (int) $filters['department_id']);
        }
        $bookings = $date ? $this->bookingsOn($date) : collect();
        $cancelled = $date ? $this->cancellationsOn($date) : collect();
        if (! empty($filters['department_id'])) {
            $cancelled = $cancelled->where('department_id', (int) $filters['department_id']);
        }

        $cells = [];
        $off = [];   // roomId => slotId => cancelled classes (cell is still free)
        foreach ($cancelled as $x) {
            $c = $x->classSchedule;
            foreach ($slots as $s) {
                if ($c && $this->occupies($c->startMinutes(), $c->endMinutes(), $s)) {
                    $off[$c->room_id][$s->id][] = $x;
                }
            }
        }
        foreach ($classes as $c) {
            foreach ($slots as $s) {
                if ($this->occupies($c->startMinutes(), $c->endMinutes(), $s)) {
                    $cells[$c->room_id][$s->id][] = ['kind' => 'class', 'item' => $c];
                }
            }
        }
        foreach ($bookings as $b) {
            foreach ($slots as $s) {
                if ($this->occupies($b->startMinutes(), $b->endMinutes(), $s)) {
                    $cells[$b->room_id][$s->id][] = ['kind' => 'booking', 'item' => $b];
                }
            }
        }
        $exams = $date ? $this->examsOn($date) : collect();
        if (! empty($filters['department_id'])) {
            $exams = $exams->where('department_id', (int) $filters['department_id']);
        }
        foreach ($exams as $x) {
            foreach ($slots as $s) {
                if ($this->occupies($x->startMinutes(), $x->endMinutes(), $s)) {
                    $cells[$x->room_id][$s->id][] = ['kind' => 'exam', 'item' => $x];
                }
            }
        }

        // a class running a few minutes into a slot leaves the slot free, but not from its first minute:
        // $edge[room][slot] = [free from, free until] in minutes
        $edge = [];
        foreach ([$classes, $bookings, $exams] as $items) {
            foreach ($items as $it) {
                [$is, $ie] = [$it->startMinutes(), $it->endMinutes()];
                foreach ($slots as $sl) {
                    [$ss, $se] = [$sl->startMinutes(), $sl->endMinutes()];
                    if (Time::overlap($is, $ie, $ss, $se) <= 0 || $this->occupies($is, $ie, $sl)) {
                        continue;
                    }
                    [$from, $until] = $edge[$it->room_id][$sl->id] ?? [$ss, $se];
                    if ($is <= $ss) {
                        $from = max($from, $ie);
                    } else {
                        $until = min($until, $is);
                    }
                    $edge[$it->room_id][$sl->id] = [$from, $until];
                }
            }
        }

        if (! empty($filters['department_id'])) {
            $usedRoomIds = array_merge(array_keys($cells), array_keys($off));
            $alloc = $semester->allocations()->where('department_id', $filters['department_id'])->pluck('room_id')->all();
            $keep = array_flip(array_merge($usedRoomIds, $alloc));
            $rooms = $rooms->filter(fn ($r) => isset($keep[$r->id]))->values();
        }

        return [$rooms, $slots, $cells, $off, $edge];
    }

    /** A class/booking "occupies" a standard slot if it covers a meaningful part of it. */
    public function occupies(int $start, int $end, TimeSlot $slot): bool
    {
        $ov = Time::overlap($start, $end, $slot->startMinutes(), $slot->endMinutes());
        return $ov >= 15 || ($ov > 0 && $ov >= ($end - $start) / 2);
    }

    /**
     * Conflicts for a booking request on a specific date.
     * @return array{classes: Collection, approved: Collection, pending: Collection}
     */
    public function conflictsFor(int $roomId, Carbon $date, string $start, string $end, ?int $ignoreBookingId = null): array
    {
        $s = Time::toMinutes($start);
        $e = Time::toMinutes($end);
        $semester = Semester::where('start_date', '<=', $date->toDateString())
            ->where('end_date', '>=', $date->toDateString())
            ->orderByDesc('is_active')->first() ?? Semester::active();

        $classes = collect();
        if ($semester) {
            $classes = $this->classesOn($semester, Days::fromDate($date), $date)
                ->where('room_id', $roomId)
                ->filter(fn ($c) => Time::overlap($s, $e, $c->startMinutes(), $c->endMinutes()) > 0)
                ->values();
        }

        $bookings = Booking::with('department')
            ->overlapping($roomId, $date->toDateString(), $start, $end)
            ->when($ignoreBookingId, fn ($q) => $q->where('id', '!=', $ignoreBookingId))
            ->orderBy('created_at')
            ->get();

        $exams = ExamSchedule::with('department')->where('room_id', $roomId)->whereDate('date', $date->toDateString())
            ->where('start_time', '<', Time::normalize($end))->where('end_time', '>', Time::normalize($start))->get();

        return [
            'classes' => $classes,
            'exams' => $exams,
            'approved' => $bookings->where('status', 'approved')->values(),
            'pending' => $bookings->filter->isPending()->values(),
        ];
    }
}
