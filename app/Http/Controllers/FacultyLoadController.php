<?php

namespace App\Http\Controllers;

use App\Models\ClassCancellation;
use App\Models\ClassSchedule;
use App\Models\Department;
use App\Models\ExamSchedule;
use App\Models\Semester;
use App\Support\Days;
use App\Support\Time;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Teacher-wise load: contact hours, classes, courses, sections, days, evening work, back-to-back runs,
 * clashes, invigilation and cancellations — per teacher (initials within a department).
 */
class FacultyLoadController extends Controller
{
    public const SORTS = ['hours', 'classes', 'courses', 'sections', 'days', 'max_day', 'faculty'];

    public function index(Request $request)
    {
        abort_unless(config('features.teacher_load'), 404);
        $semester = Semester::current();
        [$rows, $limits] = $semester ? $this->build($request, $semester) : [collect(), $this->limits($request)];
        $sort = in_array($request->input('sort'), self::SORTS, true) ? $request->input('sort') : 'hours';
        $rows = $sort === 'faculty' ? $rows->sortBy('faculty')->values() : $rows->sortByDesc($sort)->values();

        $bands = ['Overload' => 0, 'High' => 0, 'Normal' => 0, 'Light' => 0];
        foreach ($rows as $r) {
            $bands[$r['band']]++;
        }

        return view('reports.faculty-load', [
            'semester' => $semester,
            'rows' => $rows,
            'limits' => $limits,
            'sort' => $sort,
            'bands' => $bands,
            'departments' => Department::when($request->user()->isDeptAdmin() && ! $request->user()->hasGlobalAccess(), fn ($q) => $q->whereIn('id', $request->user()->managedDepartmentIds()))->orderBy('code')->get(),
            'departmentId' => $request->integer('department_id') ?: null,
            'summary' => [
                'teachers' => $rows->count(),
                'hours' => round($rows->sum('hours'), 1),
                'avg' => $rows->count() ? round($rows->avg('hours'), 1) : 0,
                'median' => $rows->count() ? round($rows->pluck('hours')->median(), 1) : 0,
                'max' => $rows->max('hours') ?? 0,
                'clashes' => $rows->sum('clashes'),
            ],
            'maxHours' => max(1, $rows->max('hours') ?? 1),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless(config('features.teacher_load'), 404);
        $semester = Semester::current();
        abort_unless($semester, 404);
        [$rows] = $this->build($request, $semester);
        $rows = $rows->sortByDesc('hours')->values();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Academic Program', 'Teacher', 'Load', 'Contact hours/week', 'Classes/week', 'Theory', 'Lab', 'Courses', 'Sections', 'Days',
                'Busiest day', 'Hours on busiest day', 'Longest back-to-back run', 'Evening classes', 'Earliest start', 'Latest end', 'Rooms', 'Teaching clashes', 'Invigilation duties', 'Cancelled classes', 'Courses taught']);
            foreach ($rows as $r) {
                fputcsv($out, [$r['department']->code, $r['faculty'], $r['band'], $r['hours'], $r['classes'], $r['theory'], $r['lab'], $r['courses'], $r['sections'],
                    $r['days'], $r['max_day_name'], $r['max_day'], $r['run'], $r['evening'], Time::pretty($r['first']), Time::pretty($r['last']), $r['rooms'],
                    $r['clashes'], $r['invigilation'], $r['cancelled'], implode(' ', $r['course_list'])]);
            }
            fclose($out);
        }, 'teacher-load.csv', ['Content-Type' => 'text/csv']);
    }

    // ------------------------------------------------------------------

    private function limits(Request $request): array
    {
        $max = (float) ($request->input('max') ?: 18);
        $min = (float) ($request->input('min') ?: 6);
        return ['max' => $max, 'min' => min($min, $max), 'high' => round($max * 0.8, 1)];
    }

    /** @return array{0: Collection, 1: array} */
    private function build(Request $request, Semester $semester): array
    {
        $limits = $this->limits($request);
        $deptId = $request->integer('department_id') ?: null;
        $u = $request->user();
        $own = $u->isDeptAdmin() && ! $u->hasGlobalAccess() ? $u->managedDepartmentIds() : null;
        if ($own !== null && ! in_array($deptId, $own, true)) {
            $deptId = null;
        }
        $q = trim((string) $request->input('q'));

        $classes = ClassSchedule::with('department')->where('semester_id', $semester->id)
            ->whereNotNull('faculty')->where('faculty', '!=', '')
            ->when($deptId, fn ($qq) => $qq->where('department_id', $deptId))
            ->when(! $deptId && $own !== null, fn ($qq) => $qq->whereIn('department_id', $own))
            ->get();

        // a class taught jointly ("TAS/MLK") counts for every teacher named
        $byTeacher = [];
        foreach ($classes as $c) {
            foreach (preg_split('/\s*[\/,&+]\s*/', strtoupper(trim($c->faculty))) as $f) {
                if ($f !== '') {
                    $byTeacher[$c->department_id.'|'.$f][] = $c;
                }
            }
        }

        $exams = ExamSchedule::where('semester_id', $semester->id)->whereNotNull('invigilators')
            ->when($deptId, fn ($qq) => $qq->where('department_id', $deptId))
            ->when(! $deptId && $own !== null, fn ($qq) => $qq->whereIn('department_id', $own))->get();
        $duty = [];
        foreach ($exams as $x) {
            foreach ($x->invigilatorList() as $f) {
                $duty[$x->department_id.'|'.$f] = ($duty[$x->department_id.'|'.$f] ?? 0) + 1;
            }
        }
        $cancelled = ClassCancellation::where('semester_id', $semester->id)->pluck('class_schedule_id')->countBy()->all();
        $departments = Department::all()->keyBy('id');

        $rows = collect($byTeacher)->map(function (array $list, string $key) use ($departments, $duty, $cancelled, $limits) {
            [$deptId, $fac] = explode('|', $key, 2);
            $list = collect($list);
            $w = fn ($c) => $c->week_pattern === 'all' ? 1 : .5;
            $hours = round($list->sum(fn ($c) => $c->durationMinutes() * $w($c)) / 60, 1);

            $perDay = [];
            $run = 0;
            $clashes = 0;
            foreach ($list->groupBy('day') as $day => $dl) {
                $perDay[$day] = round($dl->sum(fn ($c) => $c->durationMinutes() * $w($c)) / 60, 1);
                $sorted = $dl->sortBy(fn ($c) => $c->startMinutes())->values();
                $chain = 1;
                for ($i = 1; $i < $sorted->count(); $i++) {
                    $prev = $sorted[$i - 1];
                    $cur = $sorted[$i];
                    $gap = $cur->startMinutes() - $prev->endMinutes();
                    $chain = $gap >= 0 && $gap <= 15 ? $chain + 1 : 1;
                    $run = max($run, $chain);
                    for ($j = 0; $j < $i; $j++) {
                        $o = $sorted[$j];
                        $weeks = $o->week_pattern === 'all' || $cur->week_pattern === 'all' || $o->week_pattern === $cur->week_pattern;
                        if ($weeks && Time::overlap($o->startMinutes(), $o->endMinutes(), $cur->startMinutes(), $cur->endMinutes()) > 0
                            && ! ($o->course_code === $cur->course_code && $o->room_id === $cur->room_id)) {
                            $clashes++;
                        }
                    }
                }
                $run = max($run, $sorted->isNotEmpty() ? 1 : 0, $chain ?? 0);
            }
            $maxDay = $perDay ? max($perDay) : 0;
            $band = $hours > $limits['max'] ? 'Overload' : ($hours > $limits['high'] ? 'High' : ($hours >= $limits['min'] ? 'Normal' : 'Light'));

            return [
                'department' => $departments[(int) $deptId],
                'faculty' => $fac,
                'hours' => $hours,
                'classes' => $list->count(),
                'theory' => $list->where('class_type', 'theory')->count(),
                'lab' => $list->where('class_type', 'lab')->count(),
                'courses' => $list->pluck('course_code')->unique()->count(),
                'course_list' => $list->pluck('course_code')->unique()->sort()->values()->all(),
                'sections' => $list->map(fn ($c) => $c->course_code.'|'.$c->section)->unique()->count(),
                'days' => count($perDay),
                'per_day' => $perDay,
                'max_day' => $maxDay,
                'max_day_name' => $perDay ? Days::short(array_search($maxDay, $perDay)) : '',
                'run' => $run,
                'evening' => $list->filter(fn ($c) => $c->startMinutes() >= 17 * 60)->count(),
                'first' => $list->min('start_time'),
                'last' => $list->max('end_time'),
                'rooms' => $list->pluck('room_id')->unique()->count(),
                'clashes' => $clashes,
                'invigilation' => $duty[$key] ?? 0,
                'cancelled' => $list->sum(fn ($c) => $cancelled[$c->id] ?? 0),
                'band' => $band,
            ];
        })->values();

        if ($q !== '') {
            $rows = $rows->filter(fn ($r) => str_contains($r['faculty'], strtoupper($q)) || collect($r['course_list'])->contains(fn ($c) => str_contains($c, strtoupper($q))))->values();
        }
        if ($band = $request->input('band')) {
            $rows = $rows->where('band', $band)->values();
        }

        return [$rows, $limits];
    }
}
