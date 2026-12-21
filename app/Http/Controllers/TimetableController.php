<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\ClassSchedule;
use App\Models\Department;
use App\Models\Room;
use App\Models\Semester;
use App\Models\TimeSlot;
use App\Services\AvailabilityService;
use App\Support\Days;
use Carbon\Carbon;
use Illuminate\Http\Request;

class TimetableController extends Controller
{
    /** Colour-coded room × slot grid for one day. */
    public function index(Request $request, AvailabilityService $availability)
    {
        $semester = Semester::current();
        $date = $request->filled('date') ? Carbon::parse($request->input('date')) : null;
        $day = $date ? Days::fromDate($date) : (Days::parse($request->input('day')) ?? Days::fromDate(today()));

        $filters = [
            'building' => $request->input('building'),
            'type' => $request->input('type'),
            'department_id' => $request->integer('department_id') ?: null,
            'shift' => $request->input('shift'),
        ];

        [$rooms, $slots, $cells, $off] = $semester
            ? $availability->dayGrid($semester, $day, $date, $filters)
            : [collect(), collect(), [], []];

        $allocations = $semester
            ? $semester->allocations()->with('department')->get()->groupBy('room_id')
            : collect();

        // per-slot free counts for the footer, classrooms and labs apart
        $freeBySlot = ['classroom' => [], 'lab' => []];
        foreach ($slots as $s) {
            $free = $rooms->filter(fn ($r) => empty($cells[$r->id][$s->id]));
            $freeBySlot['classroom'][$s->id] = $free->where('type', '!=', 'lab')->count();
            $freeBySlot['lab'][$s->id] = $free->where('type', 'lab')->count();
        }

        return view('public.timetable', [
            'semester' => $semester,
            'day' => $day,
            'date' => $date,
            'rooms' => $rooms,
            'slots' => $slots,
            'cells' => $cells,
            'off' => $off,
            'filters' => $filters,
            'allocations' => $allocations,
            'freeBySlot' => $freeBySlot,
            'departments' => Department::orderBy('code')->get(),
            'parity' => $date && $semester ? $semester->weekParity($date) : null,
        ]);
    }

    /** Weekly timetable of a single room. */
    public function room(Room $room, AvailabilityService $availability)
    {
        $semester = Semester::current();
        $slots = TimeSlot::ordered();
        $classes = $semester
            ? ClassSchedule::with('department')->where('semester_id', $semester->id)->where('room_id', $room->id)->get()
            : collect();

        $grid = [];
        foreach ($classes as $c) {
            foreach ($slots as $s) {
                if ($availability->occupies($c->startMinutes(), $c->endMinutes(), $s)) {
                    $grid[$c->day][$s->id][] = $c;
                }
            }
        }

        $used = 0;
        foreach ($grid as $bySlot) {
            $used += count($bySlot);
        }
        $total = count(Days::codes()) * max(1, $slots->count());

        $bookings = Booking::with('department')->where('room_id', $room->id)
            ->whereDate('date', '>=', today())->whereIn('status', ['approved', 'pending_acad', 'pending_department'])
            ->orderBy('date')->orderBy('start_time')->limit(30)->get();

        $allocations = $semester ? $room->allocations()->with('department')->where('semester_id', $semester->id)->get() : collect();

        return view('public.room', compact('room', 'semester', 'slots', 'grid', 'classes', 'used', 'total', 'bookings', 'allocations'));
    }
}
