<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\ImportBatch;
use App\Models\Semester;
use App\Services\RoutineImporter;
use App\Support\Days;
use App\Support\Activity;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

class ImportController extends Controller
{
    public function index(Request $request)
    {
        $deptIds = $request->user()->managedDepartmentIds();
        $batches = ImportBatch::with(['department', 'semester', 'user'])
            ->withCount('schedules')
            ->whereIn('department_id', $deptIds)
            ->latest()->paginate(20);

        return view('imports.index', compact('batches'));
    }

    public function create(Request $request)
    {
        return view('imports.create', [
            'semesters' => Semester::orderByDesc('start_date')->get(),
            'semester' => Semester::current(),
            'departments' => Department::whereIn('id', $request->user()->managedDepartmentIds())->orderBy('code')->get(),
            'formats' => ImportBatch::FORMATS,
        ]);
    }

    public function store(Request $request, RoutineImporter $importer)
    {
        $data = $request->validate([
            'semester_id' => ['required', 'exists:semesters,id'],
            'department_id' => ['required', 'exists:departments,id'],
            'format' => ['required', Rule::in(array_keys(ImportBatch::FORMATS))],
            'day' => ['nullable', Rule::in(Days::codes())],
            'file' => ['required', 'file', 'max:20480', 'mimes:xlsx,xls,csv,txt'],
            'replace' => ['nullable', 'boolean'],
        ]);
        abort_unless($request->user()->canManageDepartment((int) $data['department_id']), 403);

        $file = $request->file('file');
        $stored = $file->storeAs('imports', now()->format('Ymd_His').'_'.preg_replace('/[^A-Za-z0-9._-]/', '_', $file->getClientOriginalName()));

        try {
            // one summary entry instead of one per class
            $batch = Activity::muted(fn () => $importer->import(
                \Illuminate\Support\Facades\Storage::disk('local')->path($stored),
                $file->getClientOriginalName(),
                Semester::findOrFail($data['semester_id']),
                Department::findOrFail($data['department_id']),
                $data['format'],
                $data['day'] ?? null,
                $request->boolean('replace'),
                $request->user(),
            ));
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        $batch->loadMissing(['department', 'semester']);
        Activity::log('imported', "Imported routine {$batch->filename} for {$batch->department?->code} ({$batch->semester?->name}): "
            ."{$batch->rows_imported} classes, {$batch->rows_skipped} cells skipped".($request->boolean('replace') ? ', replacing the old routine' : ''), $batch);

        return redirect()->route('imports.show', $batch)
            ->with('success', "Imported {$batch->rows_imported} classes.");
    }

    public function show(Request $request, ImportBatch $import)
    {
        abort_unless($request->user()->canManageDepartment($import->department_id), 403);
        $import->load(['department', 'semester', 'user']);
        $schedules = $import->schedules()->with('room')
            ->orderByRaw("FIELD(day, 'SAT','SUN','MON','TUE','WED','THU','FRI')")->orderBy('start_time')
            ->paginate(100);

        return view('imports.show', compact('import', 'schedules'));
    }

    /** Roll back an import: removes every class it created. */
    public function destroy(Request $request, ImportBatch $import)
    {
        abort_unless($request->user()->canManageDepartment($import->department_id), 403);
        $n = $import->schedules()->delete();
        $import->loadMissing('department');
        Activity::log('deleted', "Rolled back routine upload {$import->filename} ({$import->department?->code}): {$n} classes removed", $import);
        $import->delete();
        return redirect()->route('imports.index')->with('success', "Import rolled back — {$n} classes removed.");
    }

    /** Downloadable flat template. */
    public function template()
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Routine');
        $rows = [
            ['day', 'start_time', 'end_time', 'room', 'course_code', 'section', 'faculty', 'class_type', 'week_pattern'],
            ['Saturday', '08:00', '09:20', '401 (MB)', 'CSE 1101', '1A', 'RUM', 'theory', 'all'],
            ['Saturday', '09:30', '10:50', '108 (TB)', 'MATH 1101', '1B', 'FK', 'theory', 'all'],
            ['Sunday', '11:00', '12:20', 'B003 (MB)', 'CSE 2215', '5A', 'MUN', 'theory', 'all'],
            ['Friday', '08:00', '09:40', '406 (MB)', 'CSE 3186', '4A', 'TAZ', 'lab', 'odd'],
        ];
        $sheet->fromArray($rows);
        $sheet->getStyle('A1:I1')->getFont()->setBold(true);
        foreach (range('A', 'I') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $help = $book->createSheet()->setTitle('Help');
        $help->fromArray([
            ['Column', 'Meaning'],
            ['day', 'Saturday … Friday (or Sat, Sun …)'],
            ['start_time / end_time', '24h (13:00) or 12h (1:00 PM)'],
            ['room', 'Room number with building: 401 (MB), 108 (TB), B003 (MB). Basement rooms start with B / SB.'],
            ['course_code', 'e.g. CSE 1101'],
            ['section', 'e.g. 1A'],
            ['faculty', 'Faculty initial, e.g. RUM'],
            ['class_type', 'theory or lab'],
            ['week_pattern', 'all, odd (week 1,3,5…) or even (week 2,4,6…)'],
        ]);
        $help->getColumnDimension('A')->setAutoSize(true);
        $help->getColumnDimension('B')->setAutoSize(true);
        $book->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, 'routine_template.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
