<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\ClassCancellation;
use App\Models\Department;
use App\Models\ExamSchedule;
use App\Models\Room;
use App\Models\Semester;
use App\Services\AvailabilityService;
use App\Support\Days;
use App\Support\Time;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Exam routine: mid-term, final, quiz, lab and make-up exams by date and room.
 * An exam occupies its room on that date (room search, timetable and bookings respect it).
 */
class ExamController extends Controller
{
    public function __construct(private AvailabilityService $availability) {}

    public function index(Request $request)
    {
        $semester = Semester::current();
        $exams = $this->filtered($request, $semester);

        return view('exams.index', [
            'semester' => $semester,
            'exams' => $exams,
            'byDate' => $exams->groupBy(fn ($x) => $x->date->toDateString()),
            'departments' => Department::orderBy('code')->get(),
            'filters' => $request->only(['department_id', 'exam_type', 'from', 'to', 'section', 'q']),
            'issues' => $this->issues($exams),
            'summary' => [
                'exams' => $exams->map(fn ($x) => $x->department_id.'|'.$x->course_code.'|'.$x->section.'|'.$x->date->toDateString())->unique()->count(),
                'sittings' => $exams->count(),
                'days' => $exams->pluck('date')->map->toDateString()->unique()->count(),
                'rooms' => $exams->pluck('room_id')->unique()->count(),
                'students' => (int) $exams->sum('students'),
                'first' => $exams->min('date'),
                'last' => $exams->max('date'),
            ],
        ]);
    }

    public function create(Request $request)
    {
        $user = $request->user();
        return view('exams.create', [
            'semester' => Semester::current(),
            'semesters' => Semester::orderByDesc('start_date')->get(),
            'departments' => Department::whereIn('id', $user->managedDepartmentIds())->orderBy('code')->get(),
            'rooms' => Room::where('is_active', true)->orderByRaw("FIELD(building,'MB','TB','BASEMENT')")->orderBy('number')->get(),
            'departmentId' => $request->integer('department_id') ?: null,
        ]);
    }

    public function store(Request $request)
    {
        $rows = collect($request->input('rows', []))
            ->filter(fn ($r) => is_array($r) && trim((string) ($r['course_code'] ?? '')) !== '')->values()->all();
        $request->merge(['rows' => $rows]);

        $data = $request->validate([
            'semester_id' => ['required', 'exists:semesters,id'],
            'department_id' => ['required', 'exists:departments,id'],
            'exam_type' => ['required', Rule::in(array_keys(ExamSchedule::TYPES))],
            'rows' => ['required', 'array', 'min:1', 'max:300'],
            'rows.*.date' => ['required', 'date'],
            'rows.*.start_time' => ['required', 'date_format:H:i,H:i:s'],
            'rows.*.end_time' => ['required', 'date_format:H:i,H:i:s'],
            'rows.*.room_id' => ['required', 'exists:rooms,id'],
            'rows.*.course_code' => ['required', 'string', 'max:30'],
            'rows.*.course_title' => ['nullable', 'string', 'max:150'],
            'rows.*.section' => ['nullable', 'string', 'max:40'],
            'rows.*.students' => ['nullable', 'integer', 'min:1', 'max:2000'],
            'rows.*.invigilators' => ['nullable', 'string', 'max:150'],
        ], [
            'rows.required' => 'Fill in at least one exam (course code is required).',
            'rows.*.room_id.required' => 'Row :position: choose a room.',
            'rows.*.date.required' => 'Row :position: date is missing.',
        ]);
        abort_unless($request->user()->canManageDepartment((int) $data['department_id']), 403, 'This program is not assigned to you.');

        $semester = Semester::findOrFail($data['semester_id']);
        $planned = [];
        $errors = [];
        foreach ($data['rows'] as $i => $r) {
            $n = $i + 1;
            $r['course_code'] = strtoupper(trim($r['course_code']));
            $r['section'] = isset($r['section']) && trim($r['section']) !== '' ? strtoupper(trim($r['section'])) : null;
            $r['invigilators'] = isset($r['invigilators']) && trim($r['invigilators']) !== '' ? strtoupper(trim($r['invigilators'])) : null;
            $r['start_time'] = Time::normalize($r['start_time']);
            $r['end_time'] = Time::normalize($r['end_time']);
            $r['date'] = Carbon::parse($r['date'])->toDateString();
            if (Time::toMinutes($r['end_time']) <= Time::toMinutes($r['start_time'])) {
                $errors["rows.{$i}.end_time"] = "Row {$n}: end time must be after the start time.";
            }
            if (! $semester->contains(Carbon::parse($r['date']))) {
                $errors["rows.{$i}.date"] = "Row {$n}: the date is outside {$semester->name}.";
            }
            $planned[$i] = $r;
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $allow = $request->boolean('allow_clash');
        $cancelClasses = $request->boolean('cancel_classes');
        $toCancel = [];
        $warnings = [];
        foreach ($planned as $i => $r) {
            $n = $i + 1;
            $date = Carbon::parse($r['date']);
            $s = Time::toMinutes($r['start_time']);
            $e = Time::toMinutes($r['end_time']);
            $room = Room::find($r['room_id']);

            // other exams in that room / of that section
            $sameDay = ExamSchedule::with('department')->whereDate('date', $r['date'])->get()
                ->filter(fn ($x) => Time::overlap($s, $e, $x->startMinutes(), $x->endMinutes()) > 0);
            $roomExam = $sameDay->first(fn ($x) => $x->room_id === (int) $r['room_id'] && ! ($x->course_code === $r['course_code'] && $x->department_id === (int) $data['department_id']));
            if ($roomExam && ! $allow) {
                $errors["rows.{$i}.room_id"] = "Row {$n}: {$room->label()} already has the {$roomExam->department->code} {$roomExam->course_code} exam ({$roomExam->timeRange()}).";
            }
            if ($r['section']) {
                $secExam = $sameDay->first(fn ($x) => $x->department_id === (int) $data['department_id'] && strtoupper((string) $x->section) === $r['section'] && $x->course_code !== $r['course_code']);
                if ($secExam && ! $allow) {
                    $errors["rows.{$i}.section"] = "Row {$n}: section {$r['section']} already sits {$secExam->course_code} at {$secExam->timeRange()}.";
                }
            }
            foreach (array_filter(array_map('trim', preg_split('/[,;\/]+/', (string) $r['invigilators']))) as $inv) {
                $dup = $sameDay->first(fn ($x) => in_array($inv, $x->invigilatorList(), true) && $x->room_id !== (int) $r['room_id']);
                if ($dup) {
                    $warnings[] = "Row {$n}: invigilator {$inv} is also on duty in {$dup->room?->label()} ({$dup->course_code}).";
                }
            }
            if ($room->capacity && ($r['students'] ?? 0) > $room->capacity) {
                $warnings[] = "Row {$n}: {$r['students']} students but {$room->label()} seats {$room->capacity}.";
            }

            // within this list
            foreach ($planned as $k => $o) {
                if ($k >= $i || $o['date'] !== $r['date'] || Time::overlap($s, $e, Time::toMinutes($o['start_time']), Time::toMinutes($o['end_time'])) <= 0) {
                    continue;
                }
                if ((int) $o['room_id'] === (int) $r['room_id'] && $o['course_code'] !== $r['course_code'] && ! $allow) {
                    $errors["rows.{$i}.room_id"] = "Row {$n}: same room and time as row ".($k + 1).'.';
                }
                if ($r['section'] && $o['section'] === $r['section'] && $o['course_code'] !== $r['course_code'] && ! $allow) {
                    $errors["rows.{$i}.section"] = "Row {$n}: section {$r['section']} is also in row ".($k + 1).' at that time.';
                }
            }

            // regular classes and bookings in that room
            $conf = $this->availability->conflictsFor((int) $r['room_id'], $date, $r['start_time'], $r['end_time']);
            if ($conf['approved']->isNotEmpty() && ! $allow) {
                $b = $conf['approved']->first();
                $errors["rows.{$i}.room_id"] ??= "Row {$n}: {$room->label()} is booked by {$b->department->code} ({$b->timeRange()}).";
            }
            if ($conf['classes']->isNotEmpty()) {
                if ($cancelClasses) {
                    foreach ($conf['classes'] as $c) {
                        $toCancel[$c->id.'|'.$r['date']] = [$c, $r['date']];
                    }
                } elseif (! $allow) {
                    $c = $conf['classes']->first();
                    $errors["rows.{$i}.room_id"] ??= "Row {$n}: {$room->label()} has a class then ({$c->department->code} {$c->course_code}, {$c->timeRange()}). Tick \"cancel regular classes\" to free it.";
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $user = $request->user();
        $cancelled = 0;
        DB::transaction(function () use ($planned, $data, $user, $toCancel, &$cancelled) {
            foreach ($planned as $r) {
                ExamSchedule::create($r + [
                    'semester_id' => $data['semester_id'], 'department_id' => $data['department_id'],
                    'exam_type' => $data['exam_type'], 'created_by' => $user->id,
                ]);
            }
            foreach ($toCancel as [$c, $date]) {
                $x = ClassCancellation::firstOrCreate(
                    ['class_schedule_id' => $c->id, 'date' => $date],
                    ['semester_id' => $c->semester_id, 'department_id' => $c->department_id, 'room_id' => $c->room_id,
                        'reason' => 'exam', 'note' => 'Room used for an exam', 'cancelled_by' => $user->id],
                );
                $cancelled += $x->wasRecentlyCreated ? 1 : 0;
            }
        });

        $msg = count($planned).' exam '.str('sitting')->plural(count($planned)).' added.'.($cancelled ? " {$cancelled} regular ".str('class')->plural($cancelled).' in those rooms cancelled for the exam.' : '');
        return redirect()->route('exams.index', ['department_id' => $data['department_id'], 'exam_type' => $data['exam_type']])
            ->with('success', $msg)->with('warnings', $warnings);
    }

    public function destroy(Request $request, ExamSchedule $exam)
    {
        abort_unless($request->user()->canManageDepartment($exam->department_id), 403);
        $exam->delete();
        return back()->with('success', "Exam {$exam->course_code} on {$exam->date->format('d M')} removed.");
    }

    public function export(Request $request)
    {
        $semester = Semester::current();
        $exams = $this->filtered($request, $semester);
        $book = new Spreadsheet();
        $sh = $book->getActiveSheet()->setTitle('Exam routine');
        $label = ExamSchedule::TYPES[$request->input('exam_type')] ?? null;
        $type = $label ? (preg_match('/exam|quiz|test/i', $label) ? $label : $label.' exam') : 'Exam';
        $sh->setCellValue('A1', 'Northern University Bangladesh — '.$type.' routine, '.($semester?->name ?? ''))->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sh->fromArray(['Date', 'Day', 'Time', 'Academic Program', 'Course', 'Title', 'Section', 'Room', 'Students', 'Invigilators', 'Type'], null, 'A3');
        $row = 4;
        foreach ($exams as $x) {
            $sh->fromArray([$x->date->format('d M Y'), $x->date->format('l'), $x->timeRange(), $x->department->code, $x->course_code, $x->course_title,
                $x->section, $x->room?->label(), $x->students, $x->invigilators, $x->typeLabel()], null, 'A'.$row++);
        }
        $sh->getStyle('A3:K3')->getFont()->setBold(true);
        foreach (range('A', 'K') as $c) {
            $sh->getColumnDimension($c)->setAutoSize(true);
        }
        $sh->setAutoFilter('A3:K'.max(3, $row - 1));
        $sh->freezePane('A4');

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), 'exam-routine.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    // ------------------------------------------------------------------

    private function filtered(Request $request, ?Semester $semester): Collection
    {
        if (! $semester) {
            return collect();
        }
        return ExamSchedule::with(['department', 'room'])
            ->where('semester_id', $semester->id)
            ->when($request->integer('department_id'), fn ($q, $d) => $q->where('department_id', $d))
            ->when($request->input('exam_type'), fn ($q, $t) => $q->where('exam_type', $t))
            ->when($request->input('from'), fn ($q, $d) => $q->whereDate('date', '>=', $d))
            ->when($request->input('to'), fn ($q, $d) => $q->whereDate('date', '<=', $d))
            ->when($request->input('section'), fn ($q, $s) => $q->where('section', strtoupper($s)))
            ->when($request->input('q'), fn ($q, $s) => $q->where(fn ($q) => $q->where('course_code', 'like', "%{$s}%")
                ->orWhere('course_title', 'like', "%{$s}%")->orWhere('invigilators', 'like', "%{$s}%")))
            ->orderBy('date')->orderBy('start_time')->orderBy('course_code')
            ->get();
    }

    /** Problems in the listed exams: room double use, capacity, invigilator double duty, a section with two exams a day. */
    private function issues(Collection $exams): array
    {
        $out = [];
        foreach ($exams->groupBy(fn ($x) => $x->date->toDateString()) as $date => $list) {
            $list = $list->values();
            foreach ($list as $i => $a) {
                if ($a->room && $a->room->capacity && $a->students > $a->room->capacity) {
                    $out[] = ['type' => 'capacity', 'text' => "{$a->course_code} {$a->section}: {$a->students} students in {$a->room->label()} (seats {$a->room->capacity}) on ".Carbon::parse($date)->format('d M')];
                }
                for ($j = $i + 1; $j < $list->count(); $j++) {
                    $b = $list[$j];
                    if (Time::overlap($a->startMinutes(), $a->endMinutes(), $b->startMinutes(), $b->endMinutes()) <= 0) {
                        continue;
                    }
                    if ($a->room_id === $b->room_id && $a->course_code !== $b->course_code) {
                        $out[] = ['type' => 'room', 'text' => "{$a->room?->label()} has {$a->course_code} and {$b->course_code} at the same time on ".Carbon::parse($date)->format('d M')];
                    }
                    $both = array_intersect($a->invigilatorList(), $b->invigilatorList());
                    if ($both && $a->room_id !== $b->room_id) {
                        $out[] = ['type' => 'invigilator', 'text' => implode(', ', $both)." invigilate {$a->course_code} ({$a->room?->label()}) and {$b->course_code} ({$b->room?->label()}) at the same time on ".Carbon::parse($date)->format('d M')];
                    }
                }
            }
            foreach ($list->filter(fn ($x) => $x->section)->groupBy(fn ($x) => $x->department_id.'|'.$x->section) as $g) {
                $courses = $g->pluck('course_code')->unique();
                if ($courses->count() > 1) {
                    $x = $g->first();
                    $out[] = ['type' => 'section', 'text' => "{$x->department->code} section {$x->section} has {$courses->count()} exams on ".Carbon::parse($date)->format('d M').' ('.$courses->join(', ').')'];
                }
            }
        }
        return $out;
    }
}
