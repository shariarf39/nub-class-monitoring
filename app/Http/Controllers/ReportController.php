<?php

namespace App\Http\Controllers;

use App\Models\ClassSchedule;
use App\Models\Department;
use App\Models\Semester;
use App\Models\TimeSlot;
use App\Services\AnalyticsService;
use App\Services\AvailabilityService;
use App\Support\Days;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    /** "At what time which rooms are free" — full printable report for one day. */
    public function freeSlots(Request $request, AvailabilityService $availability)
    {
        $semester = Semester::current();
        $date = $request->filled('date') ? Carbon::parse($request->input('date')) : null;
        $day = $date ? Days::fromDate($date) : (Days::parse($request->input('day')) ?? Days::fromDate(today()));
        $filters = ['building' => $request->input('building'), 'type' => $request->input('type')];

        [$rooms, $slots, $cells, , $edge] = $semester
            ? $availability->dayGrid($semester, $day, $date, $filters)
            : [collect(), collect(), [], [], []];

        $report = [];
        foreach ($slots as $s) {
            $free = $rooms->filter(fn ($r) => empty($cells[$r->id][$s->id]));
            $freeClass = $free->where('type', '!=', 'lab');
            $freeLab = $free->where('type', 'lab');
            $report[] = [
                'slot' => $s,
                // classrooms and labs are listed apart
                'free' => $freeClass->groupBy('building'),
                'free_labs' => $freeLab->groupBy('building'),
                'free_class_count' => $freeClass->count(),
                'free_lab_count' => $freeLab->count(),
                'free_count' => $free->count(),
                // free rooms where a class runs a few minutes into the slot: room id => [free from, until]
                'edge' => collect($edge)->map(fn ($e) => $e[$s->id] ?? null)->filter()->only($free->pluck('id')->all())->all(),
                'busy_count' => $rooms->count() - $free->count(),
                'pct_busy' => $rooms->count() ? round(($rooms->count() - $free->count()) / $rooms->count() * 100) : 0,
                'break' => \App\Support\Breaks::nameFor($day, $s),
                'after_hours' => \App\Support\Hours::afterHours($day, $s),
            ];
        }

        // Sat–Thu evening slots are not working hours: shown apart, never as free rooms to book
        $evening = array_values(array_filter($report, fn ($r) => $r['after_hours']));
        $report = array_values(array_filter($report, fn ($r) => ! $r['after_hours']));

        // rooms with no class at all in the working hours of that day
        $openIds = collect($report)->reject(fn ($r) => $r['break'])->pluck('slot.id')->all();
        $idleAllDay = $rooms->filter(fn ($r) => empty(array_intersect_key($cells[$r->id] ?? [], array_flip($openIds))));

        return view('public.free-report', compact('semester', 'date', 'day', 'filters', 'rooms', 'report', 'evening', 'idleAllDay'));
    }

    /** How many classrooms / labs each department has been given (Day & Evening), with the room lists. */
    public function allocation(Request $request)
    {
        $semester = Semester::current();
        $allocations = $semester
            ? \App\Models\RoomAllocation::with(['room', 'department'])->where('semester_id', $semester->id)
                ->whereHas('room', fn ($q) => $q->where('is_active', true))->get()
            : collect();
        $usage = $semester
            ? ClassSchedule::where('semester_id', $semester->id)->selectRaw('department_id, count(*) n')->groupBy('department_id')->pluck('n', 'department_id')
            : collect();

        $departments = Department::orderBy('code')->get()->map(function (Department $d) use ($allocations, $usage) {
            $mine = $allocations->where('department_id', $d->id);
            $rooms = $mine->pluck('room')->unique('id');
            $classrooms = $rooms->where('type', 'classroom');
            $labs = $rooms->where('type', 'lab');
            return [
                'department' => $d,
                'day' => $mine->where('shift', 'day')->filter(fn ($a) => $a->room->type === 'classroom')->count(),
                'evening' => $mine->where('shift', 'evening')->filter(fn ($a) => $a->room->type === 'classroom')->count(),
                'classrooms' => $classrooms->count(),
                'labs' => $labs->count(),
                'seats' => $classrooms->sum('capacity'),
                'by_building' => $rooms->sortBy('number')->groupBy('building'),
                'shift_of' => $mine->groupBy('room_id')->map(fn ($g) => $g->pluck('shift')->all()),
                'classes' => $usage[$d->id] ?? 0,
            ];
        })->filter(fn ($r) => $r['classrooms'] + $r['labs'] > 0)->values(); // alphabetical (departments are read in code order)

        $unassigned = $allocations->whereNull('department_id')->groupBy(fn ($a) => $a->note ?: 'Not set');

        return view('reports.allocation', [
            'semester' => $semester,
            'rows' => $departments,
            'unassigned' => $unassigned,
            'totals' => [
                'classrooms' => \App\Models\Room::where('is_active', true)->where('type', 'classroom')->count(),
                'labs' => \App\Models\Room::where('is_active', true)->where('type', 'lab')->count(),
                'seats' => \App\Models\Room::where('is_active', true)->where('type', 'classroom')->sum('capacity'),
                'allocated' => $allocations->whereNotNull('department_id')->filter(fn ($a) => $a->room->type === 'classroom')->unique('room_id')->count(),
                'departments' => $departments->count(),
            ],
        ]);
    }

    /** Department routine + its analytics. */
    public function department(Department $department, Request $request, AnalyticsService $analytics)
    {
        $u = $request->user();
        abort_if($u->isDeptAdmin() && ! $u->hasGlobalAccess() && ! $u->canManageDepartment($department->id), 403, 'You can see only your own department\'s report.');
        $semester = Semester::current();
        $classes = $semester
            ? ClassSchedule::with('room')->where('semester_id', $semester->id)->where('department_id', $department->id)
                ->get()->sortBy(fn ($c) => Days::order($c->day).$c->start_time.$c->room?->number)
            : collect();

        $f = \App\Support\DashFilters::from($request, $department->id);
        $af = array_intersect_key($f, array_flip(['building', 'type', 'shift', 'department_id']));
        $stats = $semester ? $analytics->build($semester, $af) : null;
        $dated = $semester && $f['dated'] ? app(\App\Services\DateCapacityService::class)->build($semester, $f['from'], $f['to'], $af) : null;
        $row = $stats ? $stats['departments']->first() : null;

        $allocations = $semester
            ? $semester->allocations()->with('room')->where('department_id', $department->id)->get()
            : collect();

        return view('public.department', [
            'department' => $department,
            'semester' => $semester,
            'classes' => $classes,
            'byDay' => $classes->groupBy('day'),
            'row' => $row,
            'allocations' => $allocations,
            'slots' => TimeSlot::ordered(),
            'rankOf' => $stats ? $stats['scope']['ranked'] : 0,
            'stats' => $stats,
            'f' => $f,
            'dated' => $dated,
            'capView' => $dated ? \App\Services\DateCapacityService::asCapacity($dated) : null,
        ]);
    }
}
