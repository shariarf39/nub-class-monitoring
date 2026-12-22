<?php

namespace App\Http\Controllers;

use App\Models\ClassSchedule;
use App\Models\Department;
use App\Models\Room;
use App\Models\Semester;
use App\Models\TimeSlot;
use App\Support\Days;
use App\Support\Time;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ScheduleController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $semester = Semester::current();
        $deptIds = $user->managedDepartmentIds();

        $q = ClassSchedule::with(['department', 'room'])
            ->where('semester_id', $semester?->id)
            ->whereIn('department_id', $deptIds)
            ->when($request->integer('department_id'), fn ($q, $d) => $q->where('department_id', $d))
            ->when($request->input('day'), fn ($q, $d) => $q->where('day', $d))
            ->when($request->integer('room_id'), fn ($q, $r) => $q->where('room_id', $r))
            ->when($request->input('q'), function ($q, $s) {
                $q->where(fn ($q) => $q->where('course_code', 'like', "%{$s}%")
                    ->orWhere('section', 'like', "%{$s}%")->orWhere('faculty', 'like', "%{$s}%"));
            })
            ->orderByRaw("FIELD(day, 'SAT','SUN','MON','TUE','WED','THU','FRI')")
            ->orderBy('start_time');

        return view('schedules.index', [
            'semester' => $semester,
            'schedules' => $q->paginate(50)->withQueryString(),
            'departments' => Department::whereIn('id', $deptIds)->orderBy('code')->get(),
            'rooms' => Room::orderBy('building')->orderBy('number')->get(),
        ]);
    }

    /** Add many classes at once: a grid of rows sharing semester and department. */
    public function create(Request $request)
    {
        $user = $request->user();
        $semester = Semester::current();
        $prefill = array_filter([
            'room_id' => $request->integer('room_id') ?: null,
            'day' => $request->input('day'),
            'start_time' => $request->input('start_time'),
            'end_time' => $request->input('end_time'),
            'course_code' => $request->input('course_code'),
            'section' => $request->input('section'),
            'faculty' => $request->input('faculty'),
        ]);

        return view('schedules.batch', [
            'semester' => $semester,
            'semesters' => Semester::orderByDesc('start_date')->get(),
            'departments' => Department::whereIn('id', $user->managedDepartmentIds())->orderBy('code')->get(),
            'rooms' => Room::where('is_active', true)->orderByRaw("FIELD(building,'MB','TB','BASEMENT')")->orderBy('number')->get(),
            'slots' => TimeSlot::ordered(),
            'prefill' => $prefill,
            'departmentId' => $request->integer('department_id') ?: null,
        ]);
    }

    /** Single-class form (kept for links that pass one class). */
    public function createSingle(Request $request)
    {
        return $this->form(new ClassSchedule([
            'room_id' => $request->integer('room_id') ?: null,
            'day' => $request->input('day'),
            'start_time' => $request->input('start_time'),
            'end_time' => $request->input('end_time'),
            'week_pattern' => 'all',
            'class_type' => 'theory',
        ]), $request);
    }

    public function edit(ClassSchedule $schedule, Request $request)
    {
        $this->authorizeDept($request, $schedule->department_id);
        return $this->form($schedule, $request);
    }

    private function form(ClassSchedule $schedule, Request $request)
    {
        $user = $request->user();
        return view('schedules.form', [
            'schedule' => $schedule,
            'semester' => Semester::current(),
            'semesters' => Semester::orderByDesc('start_date')->get(),
            'departments' => Department::whereIn('id', $user->managedDepartmentIds())->orderBy('code')->get(),
            'rooms' => Room::where('is_active', true)->orderByRaw("FIELD(building,'MB','TB','BASEMENT')")->orderBy('number')->get(),
            'slots' => TimeSlot::ordered(),
        ]);
    }

    public function store(Request $request)
    {
        if ($request->has('rows')) {
            return $this->storeBatch($request);
        }
        $data = $this->validated($request);
        $data['created_by'] = $request->user()->id;
        ClassSchedule::create($data);
        return redirect()->route('schedules.index', ['department_id' => $data['department_id']])
            ->with('success', 'Class added to the routine.');
    }

    public function update(Request $request, ClassSchedule $schedule)
    {
        $this->authorizeDept($request, $schedule->department_id);
        $schedule->update($this->validated($request, $schedule));
        return redirect()->route('schedules.index', ['department_id' => $schedule->department_id])
            ->with('success', 'Class updated.');
    }

    public function destroy(Request $request, ClassSchedule $schedule)
    {
        $this->authorizeDept($request, $schedule->department_id);
        $schedule->delete();
        return back()->with('success', 'Class removed from the routine.');
    }

    private function storeBatch(Request $request)
    {
        // drop rows the user left completely empty
        $rows = collect($request->input('rows', []))
            ->filter(fn ($r) => is_array($r) && collect($r)->except(['class_type', 'week_pattern', 'day'])->filter(fn ($v) => trim((string) $v) !== '')->isNotEmpty())
            ->values()->all();
        $request->merge(['rows' => $rows]);

        $data = $request->validate([
            'semester_id' => ['required', 'exists:semesters,id'],
            'department_id' => ['required', 'exists:departments,id'],
            'rows' => ['required', 'array', 'min:1', 'max:200'],
            'rows.*.day' => ['required', Rule::in(Days::codes())],
            'rows.*.start_time' => ['required', 'date_format:H:i,H:i:s'],
            'rows.*.end_time' => ['required', 'date_format:H:i,H:i:s'],
            'rows.*.room_id' => ['required', 'exists:rooms,id'],
            'rows.*.course_code' => ['required', 'string', 'max:30'],
            'rows.*.section' => ['nullable', 'string', 'max:20'],
            'rows.*.faculty' => ['nullable', 'string', 'max:60'],
            'rows.*.class_type' => ['required', Rule::in(['theory', 'lab'])],
            'rows.*.week_pattern' => ['required', Rule::in(['all', 'odd', 'even'])],
        ], [
            'rows.required' => 'Fill in at least one class.',
            'rows.*.room_id.required' => 'Row :position: choose a room.',
            'rows.*.course_code.required' => 'Row :position: course code is missing.',
            'rows.*.start_time.required' => 'Row :position: start time is missing.',
            'rows.*.end_time.required' => 'Row :position: end time is missing.',
        ]);
        $this->authorizeDept($request, (int) $data['department_id']);

        $planned = [];
        $errors = [];
        foreach ($data['rows'] as $i => $r) {
            $r['semester_id'] = (int) $data['semester_id'];
            $r['department_id'] = (int) $data['department_id'];
            $r['course_code'] = strtoupper(trim($r['course_code']));
            $r['section'] = isset($r['section']) && trim($r['section']) !== '' ? strtoupper(trim($r['section'])) : null;
            $r['faculty'] = isset($r['faculty']) && trim($r['faculty']) !== '' ? strtoupper(trim($r['faculty'])) : null;
            $r['start_time'] = Time::normalize($r['start_time']);
            $r['end_time'] = Time::normalize($r['end_time']);
            if (Time::toMinutes($r['end_time']) <= Time::toMinutes($r['start_time'])) {
                $errors["rows.{$i}.end_time"] = 'Row '.($i + 1).': end time must be after the start time.';
            }
            $planned[$i] = $r;
        }

        if (! $request->boolean('allow_clash')) {
            $checker = app(\App\Services\ConflictChecker::class);
            foreach ($planned as $i => $r) {
                $others = $planned;
                unset($others[$i]);
                $earlier = array_filter($others, fn ($k) => $k < $i, ARRAY_FILTER_USE_KEY); // report a pair once
                $found = $checker->check($r, $earlier);
                if ($found['room']) {
                    $errors["rows.{$i}.room_id"] = 'Row '.($i + 1).': '.$found['room'][0].'.';
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $by = $request->user()->id;
        \Illuminate\Support\Facades\DB::transaction(function () use ($planned, $by) {
            foreach ($planned as $r) {
                ClassSchedule::create($r + ['created_by' => $by]);
            }
        });

        return redirect()->route('schedules.index', ['department_id' => $data['department_id']])
            ->with('success', count($planned).' '.str('class')->plural(count($planned)).' added to the routine.');
    }

    /** Live check for the multi-add grid: conflicts per row. */
    public function check(Request $request, \App\Services\ConflictChecker $checker)
    {
        $semesterId = $request->integer('semester_id');
        $deptId = $request->integer('department_id');
        $rows = array_values(array_filter((array) $request->input('rows', []), 'is_array'));
        $out = [];
        foreach ($rows as $i => $r) {
            if (empty($r['day']) || empty($r['start_time']) || empty($r['end_time'])) {
                $out[$i] = null;
                continue;
            }
            $r += ['week_pattern' => 'all'];
            $r['semester_id'] = $semesterId;
            $r['department_id'] = $deptId;
            $batch = [];
            foreach ($rows as $k => $o) {
                if ($k !== $i) {
                    $batch[$k] = $o + ['department_id' => $deptId, 'week_pattern' => 'all'];
                }
            }
            $out[$i] = $checker->check($r, $batch);
        }
        return response()->json(['rows' => $out]);
    }

    /** Rooms for a day/time: free or busy, department's own rooms first. */
    public function roomOptions(Request $request, \App\Services\ConflictChecker $checker)
    {
        $request->validate(['semester_id' => 'required|integer', 'day' => ['required', Rule::in(Days::codes())], 'start_time' => 'required', 'end_time' => 'required']);
        return response()->json($checker->roomOptions(
            $request->integer('semester_id'), $request->input('day'), $request->input('start_time'), $request->input('end_time'),
            $request->input('week_pattern', 'all'), $request->integer('department_id') ?: null,
        ));
    }

    /** Delete a department's entire routine for the current semester (before re-uploading). */
    public function bulkDelete(Request $request)
    {
        $request->validate(['department_id' => ['required', 'exists:departments,id'], 'confirm' => ['accepted']]);
        $this->authorizeDept($request, $request->integer('department_id'));
        $semester = Semester::current();
        $n = ClassSchedule::where('semester_id', $semester->id)->where('department_id', $request->integer('department_id'))->delete();
        $dept = \App\Models\Department::find($request->integer('department_id'));
        \App\Support\Activity::log('deleted', "Deleted the whole routine of {$dept?->code} for {$semester->name}: {$n} classes", $dept);
        return back()->with('success', "{$n} classes deleted.");
    }

    private function validated(Request $request, ?ClassSchedule $existing = null): array
    {
        if ($request->filled('slot_id') && ! $request->filled('start_time')) {
            $slot = TimeSlot::find($request->integer('slot_id'));
            $request->merge(['start_time' => $slot?->start_time, 'end_time' => $slot?->end_time]);
        }

        $data = $request->validate([
            'semester_id' => ['required', 'exists:semesters,id'],
            'department_id' => ['required', 'exists:departments,id'],
            'room_id' => ['required', 'exists:rooms,id'],
            'day' => ['required', Rule::in(Days::codes())],
            'start_time' => ['required', 'date_format:H:i,H:i:s'],
            'end_time' => ['required', 'date_format:H:i,H:i:s', 'after:start_time'],
            'course_code' => ['required', 'string', 'max:30'],
            'section' => ['nullable', 'string', 'max:20'],
            'faculty' => ['nullable', 'string', 'max:60'],
            'class_type' => ['required', Rule::in(['theory', 'lab'])],
            'week_pattern' => ['required', Rule::in(['all', 'odd', 'even'])],
        ]);
        $this->authorizeDept($request, (int) $data['department_id']);
        $data['course_code'] = strtoupper(trim($data['course_code']));
        $data['faculty'] = $data['faculty'] ? strtoupper(trim($data['faculty'])) : null;
        $data['start_time'] = Time::normalize($data['start_time']);
        $data['end_time'] = Time::normalize($data['end_time']);

        if (! $request->boolean('allow_clash')) {
            $clash = ClassSchedule::with('department')
                ->where('semester_id', $data['semester_id'])
                ->where('room_id', $data['room_id'])
                ->where('day', $data['day'])
                ->where('start_time', '<', $data['end_time'])
                ->where('end_time', '>', $data['start_time'])
                ->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))
                ->get()
                ->first(fn ($c) => $data['week_pattern'] === 'all' || $c->week_pattern === 'all' || $c->week_pattern === $data['week_pattern']);
            if ($clash) {
                throw ValidationException::withMessages([
                    'room_id' => "Room is already used by {$clash->department->code} {$clash->title()} ({$clash->timeRange()}). Tick \"allow clash\" to save anyway.",
                ]);
            }
        }

        return $data;
    }

    private function authorizeDept(Request $request, int $departmentId): void
    {
        abort_unless($request->user()->canManageDepartment($departmentId), 403, 'This department is not assigned to you.');
    }
}
