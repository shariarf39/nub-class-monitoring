<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\ClassCancellation;
use App\Models\ClassSchedule;
use App\Models\Department;
use App\Models\Semester;
use App\Services\AvailabilityService;
use App\Support\Days;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Class cancellations: ACAD (any department) or a department admin (own departments) records that
 * a class will not take place on a date. The room then shows as free in that slot on that date,
 * and it can be booked.
 */
class CancellationController extends Controller
{
    public function __construct(private AvailabilityService $availability) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $semester = Semester::current();
        $deptIds = $user->managedDepartmentIds();

        $query = ClassCancellation::with(['classSchedule', 'department', 'room', 'canceller'])
            ->when($semester, fn ($q) => $q->where('semester_id', $semester->id))
            ->when(! $user->hasGlobalAccess(), fn ($q) => $q->whereIn('department_id', $deptIds))
            ->when($request->integer('department_id'), fn ($q, $d) => $q->where('department_id', $d))
            ->when($request->input('when') === 'upcoming', fn ($q) => $q->whereDate('date', '>=', today()))
            ->when($request->input('when') === 'past', fn ($q) => $q->whereDate('date', '<', today()))
            ->when($request->input('reason'), fn ($q, $r) => $q->where('reason', $r));

        $stats = (clone $query)->get();

        return view('cancellations.index', [
            'semester' => $semester,
            'cancellations' => $query->orderByDesc('date')->orderBy('id')->paginate(30)->withQueryString(),
            'departments' => $user->hasGlobalAccess() ? Department::orderBy('code')->get() : Department::whereIn('id', $deptIds)->orderBy('code')->get(),
            'summary' => [
                'total' => $stats->count(),
                'upcoming' => $stats->filter(fn ($x) => $x->date->gte(today()))->count(),
                'hours' => round($stats->sum(fn ($x) => $x->classSchedule?->durationMinutes() ?? 0) / 60, 1),
                'top_reason' => $stats->groupBy('reason')->sortByDesc(fn ($g) => $g->count())->keys()->first(),
            ],
        ]);
    }

    /** Pick a date and department, then tick the classes that will not run. */
    public function create(Request $request)
    {
        $user = $request->user();
        $semester = Semester::current();
        abort_unless($semester, 404);

        $deptIds = $user->managedDepartmentIds();
        $departments = Department::whereIn('id', $deptIds)->orderBy('code')->get();

        $preset = $request->integer('class_schedule_id') ? ClassSchedule::find($request->integer('class_schedule_id')) : null;
        if ($preset && ! $user->canManageDepartment($preset->department_id)) {
            abort(403);
        }

        $date = $request->filled('date') ? Carbon::parse($request->input('date')) : ($preset ? $this->nextDate($semester, $preset) : today());
        $deptId = $preset?->department_id ?? ($request->input('department_id') === 'all' && $user->hasGlobalAccess() ? null : ($request->integer('department_id') ?: $departments->first()?->id));
        $allDepts = $user->hasGlobalAccess() && $request->input('department_id') === 'all';

        $classes = collect();
        $already = [];
        if ($semester->contains($date)) {
            $classes = $this->availability->classesOn($semester, Days::fromDate($date), $date, true)
                ->filter(fn ($c) => $allDepts ? in_array($c->department_id, $deptIds, true) : $c->department_id === $deptId)
                ->sortBy(fn ($c) => $c->start_time.$c->room?->code)->values();
            $already = $this->availability->cancelledIdsOn($date);
        }

        return view('cancellations.create', [
            'semester' => $semester,
            'date' => $date,
            'departments' => $departments,
            'deptId' => $allDepts ? 'all' : $deptId,
            'classes' => $classes,
            'already' => $already,
            'preset' => $preset,
            'inSemester' => $semester->contains($date),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'date' => ['required', 'date'],
            'reason' => ['required', Rule::in(array_keys(ClassCancellation::REASONS))],
            'note' => ['nullable', 'string', 'max:500'],
            'class_ids' => ['required', 'array', 'min:1'],
            'class_ids.*' => ['integer', 'exists:class_schedules,id'],
        ], ['class_ids.required' => 'Tick at least one class to cancel.']);

        $date = Carbon::parse($data['date'])->startOfDay();
        $semester = Semester::where('start_date', '<=', $date)->where('end_date', '>=', $date)->orderByDesc('is_active')->first();
        if (! $semester) {
            throw ValidationException::withMessages(['date' => 'That date is not inside any semester.']);
        }
        $runs = $this->availability->classesOn($semester, Days::fromDate($date), $date, true)->keyBy('id');

        $saved = 0;
        foreach (ClassSchedule::whereIn('id', $data['class_ids'])->get() as $class) {
            if (! $user->canManageDepartment($class->department_id)) {
                abort(403, 'You can only cancel your own department\'s classes.');
            }
            if (! $runs->has($class->id)) {
                throw ValidationException::withMessages(['class_ids' => "{$class->course_code} ({$class->section}) does not run on ".$date->format('D, d M Y').'.']);
            }
            $x = ClassCancellation::firstOrCreate(
                ['class_schedule_id' => $class->id, 'date' => $date->toDateString()],
                [
                    'semester_id' => $class->semester_id, 'department_id' => $class->department_id, 'room_id' => $class->room_id,
                    'reason' => $data['reason'], 'note' => $data['note'] ?? null, 'cancelled_by' => $user->id,
                ],
            );
            $saved += $x->wasRecentlyCreated ? 1 : 0;
        }

        return redirect()->route('timetable', ['date' => $date->toDateString()])
            ->with('success', "{$saved} class(es) cancelled for ".$date->format('D, d M Y').'. Their rooms now show as free in those slots.');
    }

    /** Undo a cancellation: the class runs again (refused if the room was booked meanwhile). */
    public function destroy(Request $request, ClassCancellation $cancellation)
    {
        abort_unless($request->user()->canManageDepartment($cancellation->department_id), 403);
        $class = $cancellation->classSchedule;
        if ($class) {
            $taken = Booking::overlapping($class->room_id, $cancellation->date->toDateString(), $class->start_time, $class->end_time)
                ->where('status', 'approved')->exists();
            if ($taken) {
                return back()->with('error', 'The room has been booked for that time since the class was cancelled, so the class cannot be restored. Cancel the booking first.');
            }
        }
        $cancellation->delete();

        return back()->with('success', 'Cancellation removed — the class is back on the timetable for that date.');
    }

    private function nextDate(Semester $semester, ClassSchedule $class): Carbon
    {
        $d = today()->max(Carbon::parse($semester->start_date));
        for ($i = 0; $i < 21; $i++, $d = $d->copy()->addDay()) {
            if (Days::fromDate($d) === $class->day && $class->runsInWeek($semester->weekParity($d))) {
                return $d;
            }
        }
        return today();
    }
}
