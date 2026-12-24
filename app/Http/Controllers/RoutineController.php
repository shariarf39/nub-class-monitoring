<?php

namespace App\Http\Controllers;

use App\Models\ClassSchedule;
use App\Models\Department;
use App\Models\Room;
use App\Models\Semester;
use App\Models\TimeSlot;
use App\Services\AvailabilityService;
use App\Support\Days;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Routine viewer: the same routine seen by department, section (batch), teacher, room, course or day.
 */
class RoutineController extends Controller
{
    public const VIEWS = [
        'department' => ['Academic Program', 'building'],
        'section' => ['Section / batch', 'people'],
        'faculty' => ['Teacher', 'person-badge'],
        'room' => ['Room', 'door-open'],
        'course' => ['Course', 'journal-bookmark'],
        'day' => ['Day', 'calendar-day'],
        'master' => ['All programs', 'collection'],
    ];

    public const BUILDINGS = \App\Support\RoomCode::BUILDINGS;

    public function __construct(private AvailabilityService $availability) {}

    public function index(Request $request)
    {
        $semester = Semester::current();
        $state = $this->state($request);
        $classes = $semester ? $this->classes($semester, $state) : collect();
        $slots = TimeSlot::ordered();

        $deptClasses = $semester && $state['department']
            ? ClassSchedule::where('semester_id', $semester->id)->where('department_id', $state['department']->id)
            : null;

        $master = $state['view'] === 'master' ? $this->master($classes, $slots, $state) : null;

        $grid = $this->grid($classes, $slots, $state['view'] === 'day' ? [$state['day']] : Days::codes());
        // classes in each slot of what is shown: busiest red, medium blue, the rest green
        $traffic = \App\Support\Heat::slotTraffic($slots->mapWithKeys(fn ($s) => [$s->id => $master
            ? collect($master['cells'])->sum(fn ($row) => count($row[$s->id] ?? []))
            : collect($grid)->sum(fn ($row) => count($row[$s->id] ?? []))])->all());

        return view('routine.index', [
            'semester' => $semester,
            'master' => $master,
            'buildings' => self::BUILDINGS,
            'state' => $state,
            'views' => self::VIEWS,
            'classes' => $classes,
            'slots' => $slots,
            'grid' => $grid,
            'traffic' => $traffic,
            'spill' => $this->spill['grid'] ?? [],
            'summary' => $this->summary($classes),
            'departments' => Department::orderBy('code')->get(),
            'rooms' => Room::where('is_active', true)->orderByRaw("FIELD(building,'MB','TB','BASEMENT')")->orderBy('number')->get(),
            'sections' => $deptClasses ? (clone $deptClasses)->whereNotNull('section')->where('section', '!=', '')->distinct()->orderBy('section')->pluck('section')->sort(SORT_NATURAL | SORT_FLAG_CASE)->values() : collect(),
            'faculties' => $deptClasses ? (clone $deptClasses)->whereNotNull('faculty')->where('faculty', '!=', '')->distinct()->orderBy('faculty')->pluck('faculty')->sort(SORT_NATURAL | SORT_FLAG_CASE)->values() : collect(),
            'courses' => $deptClasses ? (clone $deptClasses)->distinct()->orderBy('course_code')->pluck('course_code')->sort(SORT_NATURAL | SORT_FLAG_CASE)->values() : collect(),
            'title' => $this->title($state),
        ]);
    }

    public function export(Request $request)
    {
        $semester = Semester::current();
        abort_unless($semester, 404);
        $state = $this->state($request);
        if ($state['view'] === 'master') {
            return $this->exportMaster($semester, $state);
        }
        $classes = $this->classes($semester, $state);
        $slots = TimeSlot::ordered();
        $days = $state['view'] === 'day' ? [$state['day']] : Days::codes();
        $grid = $this->grid($classes, $slots, $days);
        $title = $this->title($state).' — '.$semester->name;

        $book = new Spreadsheet();
        $sh = $book->getActiveSheet()->setTitle('Weekly grid');
        $sh->setCellValue('A1', $title)->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sh->setCellValue('A2', 'Northern University Bangladesh · exported '.now()->format('d M Y H:i'));
        $sh->setCellValue('A4', 'Day');
        foreach ($slots->values() as $i => $s) {
            $col = $i + 2;
            $sh->setCellValue([$col, 4], $s->label."\n".$s->range());
            $sh->getColumnDimensionByColumn($col)->setWidth(24);
        }
        $sh->getColumnDimension('A')->setWidth(13);
        $row = 5;
        foreach ($days as $day) {
            if (empty($grid[$day]) && $state['view'] !== 'day') {
                continue;
            }
            $sh->setCellValue([1, $row], Days::name($day));
            foreach ($slots->values() as $i => $s) {
                $items = $grid[$day][$s->id] ?? [];
                $sh->setCellValue([$i + 2, $row], collect($items)->map(fn ($c) => $this->line($c, $state['view'])
                    .(empty($this->spill['grid'][$day][$s->id][$c->id]) ? '' : ' (continued until '.\App\Support\Time::pretty($c->end_time).')'))->join("\n"));
                if (count($items) === 1) {
                    $hex = ltrim($items[0]->department->color, '#');
                    $sh->getStyle([$i + 2, $row])->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($hex);
                    $sh->getStyle([$i + 2, $row])->getFont()->getColor()->setRGB(ltrim(Department::contrastFor('#'.$hex), '#'));
                }
            }
            $row++;
        }
        $last = $row - 1;
        $lastCol = Coordinate::stringFromColumnIndex($slots->count() + 1);
        $range = 'A4:'.$lastCol.max(4, $last);
        $sh->getStyle($range)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $sh->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('CBD5E1');
        $sh->getStyle('A4:'.$lastCol.'4')->getFont()->setBold(true);
        $sh->getStyle('A5:A'.max(5, $last))->getFont()->setBold(true);

        $list = $book->createSheet()->setTitle('List');
        $list->fromArray(['Day', 'Start', 'End', 'Course', 'Section', 'Faculty', 'Room', 'Academic Program', 'Type', 'Weeks'], null, 'A1');
        $r = 2;
        foreach ($classes as $c) {
            $list->fromArray([Days::name($c->day), substr($c->start_time, 0, 5), substr($c->end_time, 0, 5), $c->course_code, $c->section, $c->faculty,
                $c->room?->label(), $c->department->code, $c->class_type, $c->week_pattern], null, 'A'.$r++);
        }
        $list->getStyle('A1:J1')->getFont()->setBold(true);
        foreach (range('A', 'J') as $col) {
            $list->getColumnDimension($col)->setAutoSize(true);
        }
        $list->setAutoFilter('A1:J'.max(1, $r - 1));
        $list->freezePane('A2');

        $file = str($title)->slug().'.xlsx';
        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), $file, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    // ------------------------------------------------------------------

    private function state(Request $request): array
    {
        $user = $request->user();
        $view = array_key_exists($request->input('view'), self::VIEWS) ? $request->input('view') : 'department';
        $deptId = $request->integer('department_id') ?: ($user->managedDepartmentIds()[0] ?? Department::orderBy('code')->value('id'));

        return [
            'view' => $view,
            'department' => Department::find($deptId),
            'section' => strtoupper(trim((string) $request->input('section'))) ?: null,
            'faculty' => strtoupper(trim((string) $request->input('faculty'))) ?: null,
            'course' => strtoupper(trim((string) $request->input('course'))) ?: null,
            'room' => $request->integer('room_id') ? Room::find($request->integer('room_id')) : null,
            'day' => Days::parse($request->input('day')) ?? Days::fromDate(today()),
            'layout' => $request->input('layout') === 'list' ? 'list' : 'grid',
            'all_departments' => $request->boolean('all_departments'),
            'building' => array_key_exists($request->input('building'), self::BUILDINGS) ? $request->input('building') : null,
        ];
    }

    private function classes(Semester $semester, array $st): Collection
    {
        $q = ClassSchedule::with(['department', 'room'])->where('semester_id', $semester->id);
        $dept = $st['department']?->id;

        match ($st['view']) {
            'department' => $q->where('department_id', $dept),
            'section' => $q->where('department_id', $dept)->where('section', $st['section'] ?? '__none__'),
            'faculty' => $q->where('department_id', $dept)->where('faculty', $st['faculty'] ?? '__none__'),
            'course' => $q->when(! $st['all_departments'], fn ($q) => $q->where('department_id', $dept))->where('course_code', $st['course'] ?? '__none__'),
            'room' => $q->where('room_id', $st['room']?->id ?? 0),
            'day' => $q->where('day', $st['day'])->when(! $st['all_departments'], fn ($q) => $q->where('department_id', $dept)),
            'master' => $q->where('day', $st['day'])
                ->when($st['building'], fn ($q, $b) => $q->whereHas('room', fn ($r) => $r->where('building', $b))),
        };

        return $q->get()->sortBy(fn ($c) => Days::order($c->day).$c->start_time.$c->room?->code)->values();
    }

    /** day => slot_id => class ids that only run a few minutes into that slot (shown as "continued") */
    private array $spill = [];

    /**
     * Whether a class is shown in a slot: every slot it touches. A class that only runs a few minutes
     * into a slot (5:30 – 7:10 PM reaching into Evening 2) is shown there as "continued"; it is not
     * counted as using that slot anywhere in capacity.
     */
    private function place(ClassSchedule $c, TimeSlot $s, string $key, int|string $cell): bool
    {
        $ov = \App\Support\Time::overlap($c->startMinutes(), $c->endMinutes(), $s->startMinutes(), $s->endMinutes());
        if ($ov <= 0) {
            return false;
        }
        if (! $this->availability->occupies($c->startMinutes(), $c->endMinutes(), $s)) {
            $this->spill[$key][$cell][$s->id][$c->id] = true;
        }
        return true;
    }

    /** day => slot_id => [classes] */
    private function grid(Collection $classes, Collection $slots, array $days): array
    {
        $grid = array_fill_keys($days, []);
        foreach ($classes as $c) {
            if (! array_key_exists($c->day, $grid)) {
                continue;
            }
            foreach ($slots as $s) {
                if ($this->place($c, $s, 'grid', $c->day)) {
                    $grid[$c->day][$s->id][] = $c;
                }
            }
        }
        return $grid;
    }

    private function summary(Collection $classes): array
    {
        return [
            'classes' => $classes->count(),
            'hours' => round($classes->sum(fn ($c) => $c->durationMinutes() * ($c->week_pattern === 'all' ? 1 : .5)) / 60, 1),
            'days' => $classes->pluck('day')->unique()->count(),
            'rooms' => $classes->pluck('room_id')->unique()->count(),
            'faculty' => $classes->pluck('faculty')->filter()->unique()->count(),
            'sections' => $classes->map(fn ($c) => $c->course_code.'|'.$c->section)->unique()->count(),
            'labs' => $classes->where('class_type', 'lab')->count(),
            'first' => $classes->min('start_time'),
            'last' => $classes->max('end_time'),
        ];
    }

    private function title(array $st): string
    {
        $d = $st['department']?->code;
        return match ($st['view']) {
            'department' => "{$d} routine",
            'section' => "{$d} section ".($st['section'] ?? '—').' routine',
            'faculty' => "{$d} teacher ".($st['faculty'] ?? '—').' routine',
            'course' => ($st['course'] ?? 'Course').' routine',
            'room' => 'Room '.($st['room']?->label() ?? '—').' routine',
            'day' => Days::name($st['day']).' routine'.($st['all_departments'] ? ' (all departments)' : " ({$d})"),
            'master' => 'All programs — '.Days::name($st['day']).' master routine'.($st['building'] ? ' · '.self::BUILDINGS[$st['building']] : ''),
        };
    }

    /**
     * Merged routine of every department for one day: every active room (empty ones too) × every slot.
     *
     * @return array{rooms: Collection, cells: array, used: int, total: int, departments: Collection}
     */
    private function master(Collection $classes, Collection $slots, array $st): array
    {
        $rooms = Room::where('is_active', true)
            ->when($st['building'], fn ($q, $b) => $q->where('building', $b))
            ->orderByRaw("FIELD(building,'MB','TB','BASEMENT')")->orderBy('number')->get();
        $cells = [];
        foreach ($classes as $c) {
            foreach ($slots as $s) {
                if ($this->place($c, $s, 'master', $c->room_id)) {
                    $cells[$c->room_id][$s->id][] = $c;
                }
            }
        }
        $used = 0;
        foreach ($cells as $roomId => $bySlot) {
            foreach ($bySlot as $sid => $list) {
                // a room-slot counts as used only when a class really takes it (not a few minutes' overrun)
                $used += collect($list)->contains(fn ($c) => empty($this->spill['master'][$roomId][$sid][$c->id])) ? 1 : 0;
            }
        }

        return [
            'rooms' => $rooms,
            'cells' => $cells,
            'spill' => $this->spill['master'] ?? [],
            'used' => $used,
            'total' => $rooms->count() * $slots->count(),
            'departments' => $classes->pluck('department')->unique('id')->sortBy('code')->values(),
        ];
    }

    /** Excel: one sheet per day, rooms down the side, slots across, every department's classes in its colour. */
    private function exportMaster(Semester $semester, array $st)
    {
        $slots = TimeSlot::ordered();
        $book = new Spreadsheet();
        $book->removeSheetByIndex(0);
        $all = ClassSchedule::with(['department', 'room'])->where('semester_id', $semester->id)
            ->when($st['building'], fn ($q, $b) => $q->whereHas('room', fn ($r) => $r->where('building', $b)))
            ->get();
        $lastCol = Coordinate::stringFromColumnIndex($slots->count() + 1);

        foreach (Days::codes() as $day) {
            $classes = $all->where('day', $day)->sortBy('start_time');
            $m = $this->master($classes, $slots, $st);
            $sh = $book->createSheet()->setTitle(Days::name($day));
            $sh->setCellValue('A1', 'Master routine (all programs) — '.Days::name($day).' — '.$semester->name)->getStyle('A1')->getFont()->setBold(true)->setSize(14);
            $sh->setCellValue('A2', "Northern University Bangladesh · {$classes->count()} classes · {$m['used']} of {$m['total']} room-slots used, "
                .($m['total'] - $m['used']).' idle · exported '.now()->format('d M Y H:i'));
            $sh->setCellValue('A4', 'Room');
            foreach ($slots->values() as $i => $s) {
                $sh->setCellValue([$i + 2, 4], $s->label."\n".$s->range());
                $sh->getColumnDimensionByColumn($i + 2)->setWidth(22);
            }
            $sh->getColumnDimension('A')->setWidth(16);
            $row = 5;
            foreach ($m['rooms'] as $room) {
                $sh->setCellValue([1, $row], $room->label().($room->type === 'lab' ? ' (lab)' : ''));
                foreach ($slots->values() as $i => $s) {
                    $items = $m['cells'][$room->id][$s->id] ?? [];
                    if (! $items) {
                        continue;
                    }
                    $spillHere = $m['spill'][$room->id][$s->id] ?? [];
                    $sh->setCellValue([$i + 2, $row], collect($items)->map(fn ($c) => $c->department->code.': '.$this->line($c, 'room')
                        .(isset($spillHere[$c->id]) ? ' (continued until '.\App\Support\Time::pretty($c->end_time).')' : ''))->join("\n"));
                    $real = collect($items)->reject(fn ($c) => isset($spillHere[$c->id]))->values();
                    $hex = ltrim($real->count() > 1 ? '#fecaca' : ($real->first() ?? $items[0])->department->color, '#');
                    $sh->getStyle([$i + 2, $row])->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($hex);
                    $sh->getStyle([$i + 2, $row])->getFont()->getColor()->setRGB(ltrim(Department::contrastFor('#'.$hex), '#'));
                }
                $row++;
            }
            $range = 'A4:'.$lastCol.max(4, $row - 1);
            $sh->getStyle($range)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $sh->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('CBD5E1');
            $sh->getStyle('A4:'.$lastCol.'4')->getFont()->setBold(true);
            $sh->getStyle('A5:A'.max(5, $row - 1))->getFont()->setBold(true);
            $sh->freezePane('B5');
        }

        // colour key + full merged list
        $key = $book->createSheet()->setTitle('Colour key');
        $key->fromArray(['Colour', 'Code', 'Academic Program'], null, 'A1');
        $r = 2;
        foreach (Department::orderBy('code')->get() as $d) {
            $key->getStyle('A'.$r)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(ltrim($d->color, '#'));
            $key->fromArray(['', $d->code, $d->name], null, 'A'.$r++);
        }
        $key->getStyle('A'.$r)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FECACA');
        $key->fromArray(['', 'Clash', 'More than one class in the same room and slot'], null, 'A'.$r++);
        $key->fromArray(['', 'Blank', 'Idle: room free in that slot'], null, 'A'.$r);
        $key->getStyle('A1:C1')->getFont()->setBold(true);
        $key->getColumnDimension('C')->setAutoSize(true);

        $list = $book->createSheet()->setTitle('All classes');
        $list->fromArray(['Day', 'Start', 'End', 'Room', 'Academic Program', 'Course', 'Section', 'Faculty', 'Type', 'Weeks'], null, 'A1');
        $r = 2;
        foreach ($all->sortBy(fn ($c) => Days::order($c->day).$c->start_time.$c->room?->code) as $c) {
            $list->fromArray([Days::name($c->day), substr($c->start_time, 0, 5), substr($c->end_time, 0, 5), $c->room?->label(), $c->department->code,
                $c->course_code, $c->section, $c->faculty, $c->class_type, $c->week_pattern], null, 'A'.$r++);
        }
        $list->getStyle('A1:J1')->getFont()->setBold(true);
        foreach (range('A', 'J') as $col) {
            $list->getColumnDimension($col)->setAutoSize(true);
        }
        $list->setAutoFilter('A1:J'.max(1, $r - 1));
        $list->freezePane('A2');
        $book->setActiveSheetIndex(0);

        $file = 'master-routine-all-departments-'.str($semester->name)->slug().($st['building'] ? '-'.strtolower($st['building']) : '').'.xlsx';
        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), $file, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function line(ClassSchedule $c, string $view): string
    {
        $parts = [$c->course_code.($c->section ? " ({$c->section})" : '')];
        if ($view !== 'faculty' && $c->faculty) {
            $parts[] = $c->faculty;
        }
        if ($view !== 'room') {
            $parts[] = $c->room?->label();
        }
        if (in_array($view, ['room', 'course', 'day', 'master'], true)) {
            $parts[] = $c->department->code;
        }
        if ($c->week_pattern !== 'all') {
            $parts[] = $c->week_pattern;
        }
        return implode(' · ', array_filter($parts));
    }
}
