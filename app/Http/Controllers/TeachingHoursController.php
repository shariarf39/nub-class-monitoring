<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Semester;
use App\Services\TeachingHoursService;
use App\Support\Days;
use App\Support\Time;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Teaching hours report: how many hours each department teaches, theory and lab. */
class TeachingHoursController extends Controller
{
    private function filters(Request $request): array
    {
        $u = $request->user();
        $allowed = $u->hasGlobalAccess() || $u->isVc() ? null : $u->managedDepartmentIds();
        $f = $request->validate([
            'department_id' => ['nullable', 'integer'],
            'shift' => ['nullable', Rule::in(['day', 'evening'])],
            'day' => ['nullable', Rule::in(Days::codes())],
            'building' => ['nullable', 'string', 'max:10'],
            'type' => ['nullable', Rule::in(['classroom', 'lab'])],
            'class_type' => ['nullable', Rule::in(['theory', 'lab'])],
            'q' => ['nullable', 'string', 'max:60'],
            'weeks' => ['nullable', 'integer', 'min:1', 'max:30'],
        ]);
        abort_if($allowed !== null && ! empty($f['department_id']) && ! in_array((int) $f['department_id'], $allowed, true), 403, 'You can see only your own program.');
        $f['departments'] = $allowed;
        return $f;
    }

    public function index(Request $request, TeachingHoursService $service)
    {
        $semester = Semester::current();
        $f = $this->filters($request);

        return view('reports.teaching-hours', [
            'semester' => $semester,
            'f' => $f,
            'data' => $semester ? $service->build($semester, $f, $f['weeks'] ?? null) : null,
            'defaultWeeks' => $semester ? TeachingHoursService::weeks($semester) : 14,
            'departments' => Department::when($f['departments'] !== null, fn ($q) => $q->whereIn('id', $f['departments']))->orderBy('code')->get(),
        ]);
    }

    public function export(Request $request, TeachingHoursService $service)
    {
        $semester = Semester::current();
        abort_unless($semester, 404);
        $f = $this->filters($request);
        $d = $service->build($semester, $f, $f['weeks'] ?? null);
        $r1 = fn ($v) => round((float) $v, 2);

        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle('Academic Programs');
        $rows = [['Academic Program', 'Name', 'Classes/week', 'Hours/week', 'Theory h/week', 'Lab h/week', 'Lab share %', 'Theory classes/week', 'Lab classes/week',
            'Room hours/week', 'Combined (shared) h/week', "Semester hours ({$d['weeks']} weeks)", 'Semester theory h', 'Semester lab h', 'Courses', 'Theory courses', 'Lab courses',
            'Sections', 'Hours per course', 'One theory class (most common)', 'One lab (most common)', 'Days', 'Busiest day', 'Busiest day hours', 'Evening h/week', 'Rooms', 'Teachers', 'Rank by hours']];
        foreach ($d['departments'] as $r) {
            $rows[] = [$r['department']->code, $r['department']->name, $r1($r['classes']), $r1($r['hours']), $r1($r['theory']), $r1($r['lab']), $r['lab_share'],
                $r1($r['theory_classes']), $r1($r['lab_classes']), $r1($r['room_hours']), $r1($r['combined']), $r1($r['semester']), $r1($r['semester_theory']), $r1($r['semester_lab']),
                $r['courses'], $r['theory_courses'], $r['lab_courses'], $r['sections'], $r1($r['per_course']), $r['theory_len'] ? TeachingHoursService::hm($r['theory_len'] / 60) : '', $r['lab_len'] ? TeachingHoursService::hm($r['lab_len'] / 60) : '', $r['days'],
                $r['busiest'] ? Days::name($r['busiest']) : '', $r1($r['busiest_hours']), $r1($r['evening']), $r['rooms'], $r['teachers'], $r['rank']];
        }
        if ($t = $d['total']) {
            $rows[] = ['All', '', $r1($t['classes']), $r1($t['hours']), $r1($t['theory']), $r1($t['lab']), $t['lab_share'], $r1($t['theory_classes']), $r1($t['lab_classes']),
                $r1($t['room_hours']), $r1($t['combined']), $r1($t['semester']), $r1($t['semester_theory']), $r1($t['semester_lab']), $t['courses'], $t['theory_courses'], $t['lab_courses'],
                $t['sections'], $r1($t['per_course']), $t['theory_len'] ? TeachingHoursService::hm($t['theory_len'] / 60) : '', $t['lab_len'] ? TeachingHoursService::hm($t['lab_len'] / 60) : '', $t['days'], $t['busiest'] ? Days::name($t['busiest']) : '', $r1($t['busiest_hours']), $r1($t['evening']), $t['rooms'], $t['teachers'], ''];
        }
        $this->fill($sheet, $rows);

        $rows = [['Academic Program', 'Course', 'Title', 'Kind', 'Sections', 'Section list', 'Classes/week', 'Theory h/week', 'Lab h/week', 'Total h/week', 'Hours per section', "Semester hours ({$d['weeks']} weeks)", 'Avg class (min)', 'Days',
            'Theory: one class', 'Theory classes/week per section', 'Theory h/week per section', 'Theory times', 'Lab: one class', 'Lab classes/week per section', 'Lab h/week per section', 'Lab times']];
        foreach ($d['courses'] as $c) {
            $rows[] = [$c['department']->code, $c['code'], $c['title'], $c['kind'], $c['sections']->count(), $c['sections']->join(', '), $r1($c['classes']),
                $r1($c['theory']), $r1($c['lab']), $r1($c['hours']), $r1($c['per_section']), $r1($c['hours'] * $d['weeks']), $c['length'], $c['days']->join(' ')];
            foreach (['theory', 'lab'] as $kind) {
                $k = $c['kinds'][$kind] ?? null;
                array_push($rows[array_key_last($rows)], $k ? TeachingHoursService::hm($k['length'] / 60) : '', $k ? $r1($k['per_section']) : '',
                    $k ? $r1($k['hours_per_section']) : '', $k ? implode(', ', $k['times']) : '');
            }
        }
        $this->fill($book->createSheet()->setTitle('Courses'), $rows);

        $rows = [array_merge(['Academic Program'], array_map(fn ($x) => Days::name($x), Days::codes()), ['Total'])];
        foreach ($d['byDay'] as $code => $days) {
            $rows[] = array_merge([$code === 'ALL' ? 'All' : $code], array_map(fn ($x) => $r1($days[$x] ?? 0), Days::codes()), [$r1(array_sum($days))]);
        }
        $this->fill($book->createSheet()->setTitle('Hours by day'), $rows);

        $rows = [['Slot', 'Time', 'Theory h/week', 'Lab h/week', 'Total h/week']];
        foreach ($d['slots'] as $sl) {
            $x = $d['bySlot'][$sl->id] ?? [];
            $rows[] = [$sl->label, Time::range($sl->start_time, $sl->end_time), $r1($x['theory'] ?? 0), $r1($x['lab'] ?? 0), $r1(($x['theory'] ?? 0) + ($x['lab'] ?? 0))];
        }
        $this->fill($book->createSheet()->setTitle('Hours by time slot'), $rows);

        $book->setActiveSheetIndex(0);
        $tmp = tempnam(sys_get_temp_dir(), 'hrs');
        (new Xlsx($book))->save($tmp);

        return response()->download($tmp, 'teaching-hours-'.str($semester->name)->slug().'.xlsx')->deleteFileAfterSend();
    }

    private function fill($sheet, array $rows): void
    {
        $sheet->fromArray($rows, null, 'A1', true);
        $last = $sheet->getHighestColumn();
        $sheet->getStyle("A1:{$last}1")->getFont()->setBold(true);
        $sheet->freezePane('B2');
        foreach (range(1, \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($last)) as $i) {
            $sheet->getColumnDimensionByColumn($i)->setAutoSize(true);
        }
    }
}
