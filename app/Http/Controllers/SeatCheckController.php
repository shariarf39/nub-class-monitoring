<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\SectionEnrollment;
use App\Models\Semester;
use App\Services\SeatCheckService;
use App\Support\Activity;
use App\Support\Days;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Seat check: registered students vs. room seats, and the lists of registered students. */
class SeatCheckController extends Controller
{
    /** Departments the user may look at (null = all). */
    private function visibleDepartments(Request $request): ?array
    {
        $u = $request->user();
        return $u->hasGlobalAccess() || $u->isVc() ? null : $u->managedDepartmentIds();
    }

    public function index(Request $request, SeatCheckService $service)
    {
        $semester = Semester::current();
        $allowed = $this->visibleDepartments($request);
        $f = $request->validate([
            'department_id' => ['nullable', 'integer'],
            'day' => ['nullable', Rule::in(Days::codes())],
            'status' => ['nullable', Rule::in(array_keys(SeatCheckService::STATUSES))],
            'building' => ['nullable', 'string', 'max:10'],
            'type' => ['nullable', Rule::in(['classroom', 'lab'])],
        ]);
        if ($allowed !== null && ! empty($f['department_id']) && ! in_array((int) $f['department_id'], $allowed, true)) {
            abort(403, 'You can see only your own department.');
        }
        $f['departments'] = $allowed;

        $data = $semester ? $service->build($semester, $f) : null;
        $page = max(1, $request->integer('page', 1));
        $all = $data['rows'] ?? collect();
        $rows = new \Illuminate\Pagination\LengthAwarePaginator($all->forPage($page, 60)->values(), $all->count(), 60, $page,
            ['path' => $request->url()]);

        return view('seats.index', [
            'semester' => $semester,
            'data' => $data,
            'rows' => $rows,
            'f' => $f,
            'departments' => Department::when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))->orderBy('code')->get(),
        ]);
    }

    // ---------------------------------------------------------------- registered students

    public function enrollments(Request $request)
    {
        $semester = Semester::current();
        $ids = $request->user()->managedDepartmentIds();
        $dept = $request->integer('department_id') ?: null;
        abort_if($dept && ! in_array($dept, $ids, true), 403);
        $q = trim((string) $request->input('q'));

        $rows = SectionEnrollment::with('department')
            ->where('semester_id', $semester?->id)
            ->whereIn('department_id', $dept ? [$dept] : $ids)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('course_code', 'like', "%{$q}%")
                ->orWhere('course_title', 'like', "%{$q}%")->orWhere('teacher', 'like', "%{$q}%")))
            ->get()
            ->sortBy(fn ($e) => [$e->department->code, $e->course_code, $e->section])
            ->values();

        $summary = SectionEnrollment::where('semester_id', $semester?->id)->whereIn('department_id', $ids)
            ->selectRaw('department_id, count(*) sections, count(distinct course_code) courses, sum(students) students')
            ->groupBy('department_id')->get()->keyBy('department_id');

        return view('seats.enrollments', [
            'semester' => $semester,
            'rows' => $rows,
            'summary' => $summary,
            'departments' => Department::whereIn('id', $ids)->orderBy('code')->get(),
            'dept' => $dept,
            'q' => $q,
            'edit' => $request->integer('edit') ? $rows->firstWhere('id', $request->integer('edit')) : null,
        ]);
    }

    private function rules(): array
    {
        return [
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'course_code' => ['required', 'string', 'max:30', 'regex:/^\s*[A-Za-z]{2,6}\s*-?\s*\d{3,4}[A-Za-z]?\s*$/'],
            'section' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+$/'],
            'course_title' => ['nullable', 'string', 'max:255'],
            'students' => ['required', 'integer', 'min:0', 'max:5000'],
            'teacher' => ['nullable', 'string', 'max:30'],
        ];
    }

    public function store(Request $request)
    {
        $semester = Semester::current();
        abort_unless($semester, 404);
        $data = $request->validate($this->rules(), ['course_code.regex' => 'Write the course code like "CSE 1101".']);
        abort_unless($request->user()->canManageDepartment((int) $data['department_id']), 403);
        $data['course_code'] = SectionEnrollment::normaliseCode(str_replace('-', ' ', $data['course_code']));
        $data['section'] = strtoupper($data['section']);

        $e = SectionEnrollment::updateOrCreate(
            ['semester_id' => $semester->id, 'department_id' => $data['department_id'], 'course_code' => $data['course_code'], 'section' => $data['section']],
            $data
        );

        return redirect()->route('seats.enrollments', ['department_id' => $data['department_id']])
            ->with('success', "Saved {$e->course_code} section {$e->section}: {$e->students} students. The seat check is updated.");
    }

    public function update(Request $request, SectionEnrollment $enrollment)
    {
        abort_unless($request->user()->canManageDepartment($enrollment->department_id), 403);
        $data = $request->validate($this->rules(), ['course_code.regex' => 'Write the course code like "CSE 1101".']);
        abort_unless($request->user()->canManageDepartment((int) $data['department_id']), 403);
        $data['course_code'] = SectionEnrollment::normaliseCode(str_replace('-', ' ', $data['course_code']));
        $data['section'] = strtoupper($data['section']);
        $clash = SectionEnrollment::where('semester_id', $enrollment->semester_id)->where('department_id', $data['department_id'])
            ->where('course_code', $data['course_code'])->where('section', $data['section'])->where('id', '!=', $enrollment->id)->exists();
        if ($clash) {
            return back()->withInput()->with('error', "{$data['course_code']} section {$data['section']} is already in the list.");
        }
        $enrollment->update($data);

        return redirect()->route('seats.enrollments', ['department_id' => $enrollment->department_id])
            ->with('success', "Updated {$enrollment->course_code} section {$enrollment->section}.");
    }

    public function destroy(Request $request, SectionEnrollment $enrollment)
    {
        abort_unless($request->user()->canManageDepartment($enrollment->department_id), 403);
        $enrollment->delete();

        return back()->with('success', "Removed {$enrollment->course_code} section {$enrollment->section}.");
    }

    // ---------------------------------------------------------------- bulk upload

    public function importForm(Request $request)
    {
        return view('seats.import', [
            'semester' => Semester::current(),
            'semesters' => Semester::orderByDesc('start_date')->get(),
            'departments' => Department::whereIn('id', $request->user()->managedDepartmentIds())->orderBy('code')->get(),
        ]);
    }

    public function import(Request $request)
    {
        $data = $request->validate([
            'semester_id' => ['required', 'exists:semesters,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'file' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls,csv,txt'],
            'replace' => ['nullable', 'boolean'],
        ]);
        $u = $request->user();
        $fixed = ! empty($data['department_id']) ? (int) $data['department_id'] : null;
        abort_if($fixed && ! $u->canManageDepartment($fixed), 403);

        try {
            $rows = $this->readRows($request->file('file')->getRealPath(), $request->file('file')->getClientOriginalExtension());
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'The file could not be read: '.$e->getMessage());
        }

        $codes = Department::pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id])->all();
        $good = [];
        $errors = [];
        foreach ($rows as $n => $r) {
            $line = $n + 2;
            $deptId = $fixed;
            if (! $deptId) {
                $deptId = $codes[strtoupper(trim((string) ($r['department'] ?? '')))] ?? null;
                if (! $deptId) {
                    $errors[] = "Row {$line}: unknown department \"".($r['department'] ?? '')."\".";
                    continue;
                }
            }
            if (! $u->canManageDepartment($deptId)) {
                $errors[] = "Row {$line}: you cannot change this department's list.";
                continue;
            }
            $code = SectionEnrollment::normaliseCode(str_replace('-', ' ', (string) ($r['course_code'] ?? '')));
            $sec = strtoupper(trim((string) ($r['section'] ?? '')));
            $students = trim((string) ($r['students'] ?? ''));
            if (! preg_match('/^[A-Z]{2,6} \d{3,4}[A-Z]?$/', $code)) {
                $errors[] = "Row {$line}: course code \"{$code}\" is not like \"CSE 1101\".";
                continue;
            }
            if (! preg_match('/^[A-Z0-9]{1,10}$/', $sec)) {
                $errors[] = "Row {$line}: section \"{$sec}\" should be a letter such as A.";
                continue;
            }
            if (! preg_match('/^\d{1,4}$/', $students)) {
                $errors[] = "Row {$line}: number of students \"{$students}\" is not a whole number.";
                continue;
            }
            $good[$deptId.'|'.$code.'|'.$sec] = [
                'department_id' => $deptId, 'course_code' => $code, 'section' => $sec, 'students' => (int) $students,
                'course_title' => mb_substr(trim((string) ($r['course_title'] ?? '')), 0, 255) ?: null,
                'teacher' => mb_substr(trim((string) ($r['teacher'] ?? '')), 0, 30) ?: null,
            ];
        }

        if (! $good) {
            return back()->withInput()->with('error', 'Nothing was saved. '.($errors ? implode(' ', array_slice($errors, 0, 5)) : 'The file has no rows.'));
        }

        $semesterId = (int) $data['semester_id'];
        $depts = collect($good)->pluck('department_id')->unique()->values()->all();
        $created = $updated = $removed = 0;
        Activity::muted(function () use ($good, $semesterId, $depts, $request, &$created, &$updated, &$removed) {
            \DB::transaction(function () use ($good, $semesterId, $depts, $request, &$created, &$updated, &$removed) {
                if ($request->boolean('replace')) {
                    $removed = SectionEnrollment::where('semester_id', $semesterId)->whereIn('department_id', $depts)->delete();
                }
                foreach ($good as $row) {
                    $e = SectionEnrollment::updateOrCreate(
                        ['semester_id' => $semesterId, 'department_id' => $row['department_id'], 'course_code' => $row['course_code'], 'section' => $row['section']],
                        $row
                    );
                    $e->wasRecentlyCreated ? $created++ : $updated++;
                }
            });
        });
        $deptCodes = Department::whereIn('id', $depts)->orderBy('code')->pluck('code')->join(', ');
        if ($request->boolean('replace')) {
            $created = count($good);
            $updated = 0;
        }
        Activity::log('imported', "Uploaded registered students for {$deptCodes}: {$created} sections added, {$updated} updated"
            .($request->boolean('replace') ? ", old list replaced ({$removed} removed)" : '').(count($errors) ? ', '.count($errors).' rows skipped' : ''));

        return redirect()->route('seats.enrollments', count($depts) === 1 ? ['department_id' => $depts[0]] : [])
            ->with('success', "Saved ".count($good)." sections for {$deptCodes}. The seat check is updated.")
            ->with('import_errors', $errors);
    }

    /** @return array<int, array<string, string>> rows keyed by header */
    private function readRows(string $path, string $ext): array
    {
        $ext = strtolower($ext);
        if (in_array($ext, ['csv', 'txt'], true)) {
            $reader = IOFactory::createReader('Csv');
        } else {
            $reader = IOFactory::createReaderForFile($path);
        }
        $reader->setReadDataOnly(true);
        $grid = $reader->load($path)->getActiveSheet()->toArray(null, true, true, false);

        $alias = [
            'department' => ['department', 'dept', 'program', 'programme'],
            'course_code' => ['course_code', 'course code', 'code', 'course'],
            'section' => ['section', 'sec'],
            'course_title' => ['course_title', 'course title', 'title', 'course name'],
            'students' => ['students', 'no. of student', 'no of student', 'no. of students', 'registered', 'total', 'number of students'],
            'teacher' => ['teacher', 'faculty', 'teacher initial'],
        ];
        $map = null;
        $rows = [];
        foreach ($grid as $cells) {
            $cells = array_map(fn ($v) => trim(preg_replace('/\s+/', ' ', (string) $v)), $cells);
            if ($map === null) {
                $found = [];
                foreach ($cells as $i => $h) {
                    foreach ($alias as $key => $names) {
                        if (in_array(strtolower($h), $names, true) && ! isset($found[$key])) {
                            $found[$key] = $i;
                        }
                    }
                }
                if (isset($found['course_code'], $found['section'], $found['students'])) {
                    $map = $found;
                }
                continue;
            }
            if (! array_filter($cells, fn ($v) => $v !== '')) {
                continue;
            }
            $rows[] = array_map(fn ($i) => $cells[$i] ?? '', $map);
        }
        if ($map === null) {
            throw new \RuntimeException('no header row with "course_code", "section" and "students" was found.');
        }
        return $rows;
    }

    public function template()
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle('Registered students');
        $sheet->fromArray([
            ['department', 'course_code', 'section', 'course_title', 'students', 'teacher'],
            ['CSE', 'CSE 1101', 'A', 'Computer Fundamentals', 42, 'ABC'],
            ['CSE', 'CSE 1102', 'B', 'Computer Fundamentals Lab', 21, 'ABC'],
        ]);
        $sheet->getStyle('A1:F1')->getFont()->setBold(true);
        foreach (range('A', 'F') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $tmp = tempnam(sys_get_temp_dir(), 'enr');
        (new Xlsx($book))->save($tmp);

        return response()->download($tmp, 'registered-students-template.xlsx')->deleteFileAfterSend();
    }
}
