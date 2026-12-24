<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\ClassSchedule;
use App\Models\Department;
use App\Models\Room;
use App\Models\RoomAllocation;
use App\Models\Semester;
use App\Models\TimeSlot;
use App\Models\User;
use App\Services\RoutineImporter;
use App\Support\RoomCode;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

class DatabaseSeeder extends Seeder
{
    /** code => [name, shift, colour] */
    private const DEPARTMENTS = [
        'CSE' => ['Computer Science & Engineering', 'day', '#2563eb'],
        'ECSE' => ['Computer Science & Engineering (Evening/Weekend)', 'evening', '#60a5fa'],
        'EEE' => ['Electrical & Electronic Engineering', 'day', '#dc2626'],
        'EEEE' => ['Electrical & Electronic Engineering (Evening)', 'evening', '#f87171'],
        'BTX' => ['Textile Engineering', 'day', '#16a34a'],
        'EBTX' => ['Textile Engineering (Evening)', 'evening', '#86efac'],
        'CE' => ['Civil Engineering', 'day', '#ea580c'],
        'ME' => ['Mechanical Engineering', 'day', '#92400e'],
        'CEME' => ['Civil & Mechanical Engineering (Evening)', 'evening', '#f59e0b'],
        'BBA' => ['Business Administration', 'day', '#7c3aed'],
        'LLB' => ['Law (LLB)', 'day', '#0f766e'],
        'LLM' => ['Law (LLM)', 'evening', '#2dd4bf'],
        'ELL' => ['English Language & Literature', 'day', '#db2777'],
        'BANGLA' => ['Bangla', 'day', '#65a30d'],
        'BPH' => ['Pharmacy (B.Pharm)', 'day', '#0891b2'],
        'MPHARM' => ['Pharmacy (M.Pharm)', 'evening', '#67e8f9'],
        'INSTITUTE' => ['Institute / Diploma', 'day', '#475569'],
    ];

    /** spellings used in the room sheet → department code */
    private const ALIASES = [
        'CSE' => 'CSE', 'ECSE' => 'ECSE', 'EEE' => 'EEE', 'EEEE' => 'EEEE', 'BTX' => 'BTX', 'EBTX' => 'EBTX',
        'CE' => 'CE', 'ME' => 'ME', 'CE & ME' => 'CEME', 'ME & CE' => 'CEME', 'BBA' => 'BBA', 'LLB' => 'LLB',
        'LLM' => 'LLM', 'ELL' => 'ELL', 'BANGLA' => 'BANGLA', 'B. PH' => 'BPH', 'B.PH' => 'BPH',
        'M.PHARM' => 'MPHARM', 'INSTITUTE' => 'INSTITUTE', 'DIPLOMA' => 'INSTITUTE', 'BBA/CSE' => 'BBA',
    ];

    /** lab sheet group → [day owner, evening user] */
    private const LAB_GROUPS = [
        'CSE' => ['CSE', 'ECSE'], 'BBA' => ['BBA', null], 'EEE' => ['EEE', 'EEEE'],
        'CE & ME' => ['CEME', 'CEME'], 'TEXTILE' => ['BTX', 'EBTX'], 'PHARMACY' => ['BPH', 'MPHARM'],
    ];

    /**
     * Corrections to rooms.xlsx, checked against the Fall 2026 routines: the room sheet gives these
     * room-shifts to a department that never teaches there (or to nobody), while another department
     * uses them every week. Rooms two departments both use are left as the sheet has them.
     * [room, shift, department, why]
     */
    private const ALLOCATION_FIXES = [
        ['621 (MB)', 'day', 'CE', 'CE teaches 26 room-slots here, ME 6'],
        ['626 (MB)', 'day', 'ME', 'ME teaches 18 room-slots here, CE none'],
        ['B016 (MB)', 'day', 'CE', 'BBA has no class here, CE has 3'],
        ['106 (TB)', 'day', 'BTX', 'ELL has no class here, BTX has 6'],
        ['106 (TB)', 'evening', 'EBTX', 'EEEE has no class here, EBTX has 4 (Friday)'],
        ['625 (MB)', 'evening', 'MPHARM', 'M.Pharm teaches here on Friday; B.Pharm has no evening class'],
        ['208 (MB)', 'evening', 'EEEE', 'no evening owner; EEEE has 18 room-slots here'],
        ['111 (TB)', 'evening', 'EEEE', 'no evening owner; EEEE has 3 room-slots here'],
        ['106 (MB)', 'evening', 'LLM', 'no owner; all LLM classes are here'],
    ];

    /** Rooms in rooms.xlsx that are not classrooms and are removed: label => why */
    private const REMOVED_ROOMS = [
        '411 (MB)' => 'NCPC-ICPC contest lab, not a classroom',
    ];

    public function run(): void
    {
        // seeding is setup, not user activity
        \App\Support\Activity::muted(fn () => $this->seedAll());
    }

    private function seedAll(): void
    {
        $depts = [];
        foreach (self::DEPARTMENTS as $code => [$name, $shift, $color]) {
            $depts[$code] = Department::updateOrCreate(['code' => $code], compact('name', 'shift', 'color'));
        }

        $this->seedTimeSlots();

        $semester = Semester::updateOrCreate(['term' => 'Fall', 'year' => 2026], [
            'name' => 'Fall 2026',
            'start_date' => '2026-09-12',
            'end_date' => '2026-12-31',
            'notes' => 'Week 1 = 12–18 Sep 2026 (odd week).',
        ]);
        $semester->activate();

        $this->seedRooms($semester, $depts);
        $this->seedUsers($depts);
        $this->seedRoutines($semester, $depts);
        $this->fixAllocations($semester, $depts);
        $this->seedEnrollments($semester, $depts);
    }

    /** Registered students per section (Course-wise Number of Registered Students, Fall 2026). */
    public function seedEnrollments(Semester $semester, array $depts): void
    {
        $path = database_path('seeders/data/enrollments_fall2026.csv');
        if (! is_file($path)) {
            return;
        }
        $fh = fopen($path, 'r');
        $head = fgetcsv($fh);
        $n = 0;
        while (($row = fgetcsv($fh)) !== false) {
            $r = array_combine($head, $row);
            $dept = $depts[$r['department']] ?? null;
            if (! $dept) {
                continue;
            }
            \App\Models\SectionEnrollment::updateOrCreate(
                ['semester_id' => $semester->id, 'department_id' => $dept->id, 'course_code' => $r['course_code'], 'section' => $r['section']],
                ['course_title' => $r['course_title'], 'students' => (int) $r['students'], 'teacher' => $r['teacher'] ?: null]
            );
            $n++;
        }
        fclose($fh);
        $this->command?->info("Registered students: {$n} sections.");
    }

    private function fixAllocations(Semester $semester, array $depts): void
    {
        foreach (self::ALLOCATION_FIXES as [$label, $shift, $code, $why]) {
            $p = RoomCode::parse($label);
            $room = $p ? Room::where('building', $p['building'])->where('number', $p['number'])->first() : null;
            if (! $room) {
                $this->command?->warn("Allocation fix skipped, room not found: {$label}");
                continue;
            }
            RoomAllocation::updateOrCreate(
                ['semester_id' => $semester->id, 'room_id' => $room->id, 'shift' => $shift],
                ['department_id' => $depts[$code]->id, 'note' => $why]
            );
        }
        $this->command?->info('Room allocations corrected: '.count(self::ALLOCATION_FIXES).'.');

        // rooms that are not classrooms: removed from the system
        foreach (array_keys(self::REMOVED_ROOMS) as $label) {
            $p = RoomCode::parse($label);
            $room = $p ? Room::where('building', $p['building'])->where('number', $p['number'])->first() : null;
            if ($room && ! $room->schedules()->exists()) {
                RoomAllocation::where('room_id', $room->id)->delete();
                $room->delete();
            }
        }
    }

    private function seedTimeSlots(): void
    {
        if (TimeSlot::exists()) {
            return;
        }
        $slots = [
            ['Slot 1', '08:00', '09:20', 'day'],
            ['Slot 2', '09:30', '10:50', 'day'],
            ['Slot 3', '11:00', '12:20', 'day'],
            ['Slot 4', '13:00', '14:20', 'day'],
            ['Slot 5', '14:30', '15:50', 'day'],
            ['Slot 6', '16:00', '17:20', 'day'],
            ['Evening 1', '17:30', '18:50', 'evening'],
            ['Evening 2', '19:00', '20:20', 'evening'],
            ['Evening 3', '20:30', '21:30', 'evening'],
        ];
        foreach ($slots as $i => [$label, $s, $e, $shift]) {
            TimeSlot::create(['label' => $label, 'start_time' => $s, 'end_time' => $e, 'shift' => $shift, 'sort' => $i + 1]);
        }
    }

    private function dept(array $depts, ?string $label): ?Department
    {
        $key = strtoupper(trim((string) $label));
        $code = self::ALIASES[$key] ?? null;
        return $code ? $depts[$code] : null;
    }

    private function seedRooms(Semester $semester, array $depts): void
    {
        $path = database_path('seeders/data/rooms.xlsx');
        if (! is_file($path)) {
            $this->command?->warn('rooms.xlsx not found — skipping rooms.');
            return;
        }
        $book = IOFactory::load($path);

        // classrooms + day/evening allocation
        $sheet = $book->getSheetByName('All Day_Fall-26');
        $rows = $sheet->toArray(null, true, false, false);
        $count = 0;
        foreach ($rows as $row) {
            [$label, $capacity, $day, $evening] = array_pad($row, 4, null);
            $p = RoomCode::parse((string) $label);
            if (! $p || ! is_numeric($capacity)) {
                continue;
            }
            $room = Room::updateOrCreate(
                ['building' => $p['building'], 'number' => $p['number']],
                ['capacity' => (int) $capacity, 'type' => 'classroom', 'is_active' => true]
            );
            $count++;
            foreach (['day' => $day, 'evening' => $evening] as $shift => $value) {
                $d = $this->dept($depts, $value);
                RoomAllocation::updateOrCreate(
                    ['semester_id' => $semester->id, 'room_id' => $room->id, 'shift' => $shift],
                    ['department_id' => $d?->id, 'note' => $d ? null : (trim((string) $value) ?: null)]
                );
            }
        }

        // labs
        $sheet = $book->getSheetByName('Lab Room Info');
        $group = null;
        $labs = 0;
        foreach ($sheet->toArray(null, true, false, false) as $row) {
            [$a, $b, $c] = array_pad($row, 3, null);
            $key = strtoupper(trim((string) $a));
            if (isset(self::LAB_GROUPS[$key])) {
                $group = self::LAB_GROUPS[$key];
                continue;
            }
            if (! $group || ! is_numeric($a) || ! $b) {
                continue;
            }
            $p = RoomCode::parse((string) $b);
            if (! $p) {
                continue;
            }
            $owner = $depts[$group[0]];
            $room = Room::firstOrNew(['building' => $p['building'], 'number' => $p['number']]);
            if (! $room->exists) {
                $room->fill(['type' => 'lab', 'capacity' => 40, 'is_active' => true]);
                $room->owner_department_id = $owner->id;
                foreach (['day' => $group[0], 'evening' => $group[1]] as $shift => $code) {
                    if ($code) {
                        $room->save();
                        RoomAllocation::updateOrCreate(
                            ['semester_id' => $semester->id, 'room_id' => $room->id, 'shift' => $shift],
                            ['department_id' => $depts[$code]->id]
                        );
                    }
                }
            }
            $room->lab_name = trim((string) $c);
            $room->save();
            $labs++;
        }

        $this->command?->info("Rooms: {$count} classrooms, {$labs} labs.");
    }

    private function seedUsers(array $depts): void
    {
        $users = [
            ['Super Admin', 'admin@nub.ac.bd', 'super_admin', 'System Administrator', []],
            ['Academic Office', 'acad@nub.ac.bd', 'acad', 'Academic Affairs (ACAD)', []],
            ['Vice Chancellor', 'vc@nub.ac.bd', 'vc', 'Vice Chancellor', []],
            ['CSE Head / Coordinator', 'cse@nub.ac.bd', 'dept_admin', 'Head, Dept. of CSE', ['CSE', 'ECSE']],
            ['EEE Head / Coordinator', 'eee@nub.ac.bd', 'dept_admin', 'Head, Dept. of EEE', ['EEE', 'EEEE']],
            ['Textile Head / Coordinator', 'textile@nub.ac.bd', 'dept_admin', 'Head, Dept. of Textile', ['BTX', 'EBTX']],
            ['CE & ME Coordinator', 'ceme@nub.ac.bd', 'dept_admin', 'Coordinator, CE & ME', ['CE', 'ME', 'CEME']],
            ['BBA Head / Coordinator', 'bba@nub.ac.bd', 'dept_admin', 'Head, Dept. of Business Administration', ['BBA']],
            ['Law Head / Coordinator', 'law@nub.ac.bd', 'dept_admin', 'Head, Dept. of Law', ['LLB', 'LLM']],
            ['ELL Head / Coordinator', 'ell@nub.ac.bd', 'dept_admin', 'Head, Dept. of ELL', ['ELL']],
            ['Bangla Head / Coordinator', 'bangla@nub.ac.bd', 'dept_admin', 'Head, Dept. of Bangla', ['BANGLA']],
            ['Pharmacy Head / Coordinator', 'pharmacy@nub.ac.bd', 'dept_admin', 'Head, Dept. of Pharmacy', ['BPH', 'MPHARM']],
            ['Institute Coordinator', 'institute@nub.ac.bd', 'dept_admin', 'Coordinator, Institute', ['INSTITUTE']],
        ];
        foreach ($users as [$name, $email, $role, $designation, $codes]) {
            $user = User::firstOrCreate(['email' => $email], [
                'name' => $name, 'password' => 'password', 'role' => $role,
                'designation' => $designation, 'is_active' => true,
            ]);
            $user->departments()->sync(array_map(fn ($c) => $depts[$c]->id, $codes));
        }
    }

    private function seedRoutines(Semester $semester, array $depts): void
    {
        $importer = app(RoutineImporter::class);
        $files = [
            ['cse_fall2026.xlsx', 'CSE', 'grid', null],
            ['ecse_fall2026.xlsx', 'ECSE', 'period', 'FRI'],
            // converted from the PDF / image routines in the routine zip (flat CSV)
            ['eee_fall2026.csv', 'EEE', 'flat', null],
            ['eeee_fall2026.csv', 'EEEE', 'flat', null],
            ['ce_fall2026.csv', 'CE', 'flat', null],
            ['me_fall2026.csv', 'ME', 'flat', null],
            // Friday diploma batches of CE & ME (sections prefixed CE- / ME-)
            ['ceme_fall2026.csv', 'CEME', 'flat', null],
            ['btx_fall2026.csv', 'BTX', 'flat', null],
            ['ebtx_fall2026.csv', 'EBTX', 'flat', null],
            ['bba_fall2026.csv', 'BBA', 'flat', null],
            ['llb_fall2026.csv', 'LLB', 'flat', null],
            ['llm_fall2026.csv', 'LLM', 'flat', null],
            ['ell_fall2026.csv', 'ELL', 'flat', null],
            ['bangla_fall2026.csv', 'BANGLA', 'flat', null],
            ['bph_fall2026.csv', 'BPH', 'flat', null],
            ['mpharm_fall2026.csv', 'MPHARM', 'flat', null],
        ];
        foreach ($files as [$file, $code, $format, $day]) {
            $path = database_path('seeders/data/'.$file);
            if (! is_file($path)) {
                continue;
            }
            $batch = $importer->import($path, $file, $semester, $depts[$code], $format, $day, true);
            $this->command?->info("{$code}: {$batch->rows_imported} classes imported, {$batch->rows_skipped} cells skipped, ".count($batch->warnings ?? []).' notes.');
        }
        $this->dropCrossDepartmentDuplicates($semester);
        $this->seedDatedLabs($semester, $depts['EEEE']);
    }

    /**
     * A service course can appear in two routines (e.g. a CSE teacher's Bangla class is listed by
     * both CSE and Bangla). Keep one copy, preferring the one that names the student section.
     */
    private function dropCrossDepartmentDuplicates(Semester $semester): void
    {
        $dupes = DB::table('class_schedules as a')
            ->join('class_schedules as b', function ($j) {
                $j->on('a.room_id', '=', 'b.room_id')->on('a.day', '=', 'b.day')
                    ->on('a.start_time', '=', 'b.start_time')->on('a.semester_id', '=', 'b.semester_id')
                    ->on('a.department_id', '<>', 'b.department_id')
                    ->whereRaw("REPLACE(a.course_code, ' ', '') = REPLACE(b.course_code, ' ', '')");
            })
            ->where('a.semester_id', $semester->id)
            ->where(fn ($q) => $q->whereNull('a.section')->orWhere('a.section', ''))
            ->whereNotNull('b.section')->where('b.section', '<>', '')
            ->pluck('a.id');
        if ($dupes->isNotEmpty()) {
            ClassSchedule::whereIn('id', $dupes)->delete();
            $this->command?->info("Removed {$dupes->count()} class(es) listed by two departments (kept the copy with the section).");
        }
    }

    /** EEE evening Saturday labs run on specific dates only: stored as approved bookings. */
    private function seedDatedLabs(Semester $semester, Department $dept): void
    {
        $path = database_path('seeders/data/eeee_saturday_labs.json');
        if (! is_file($path)) {
            return;
        }
        $user = User::where('email', 'eee@nub.ac.bd')->first();
        $acad = User::where('email', 'acad@nub.ac.bd')->first();
        $count = 0;
        foreach (json_decode(file_get_contents($path), true) as $lab) {
            $p = RoomCode::parse($lab['room']);
            $room = Room::where('number', $p['number'])->where('building', $p['building'])->first();
            if (! $room) {
                continue;
            }
            Booking::updateOrCreate([
                'room_id' => $room->id, 'date' => $lab['date'],
                'start_time' => sprintf('%02d:%02d:00', intdiv($lab['start'], 60), $lab['start'] % 60),
            ], [
                'semester_id' => $semester->id, 'department_id' => $dept->id, 'requested_by' => $user?->id,
                'initiated_by' => 'department',
                'end_time' => sprintf('%02d:%02d:00', intdiv($lab['end'], 60), $lab['end'] % 60),
                'purpose' => 'extra_class',
                'title' => "{$lab['course']} lab ({$lab['section']}) – {$lab['faculty']}",
                'description' => 'Saturday lab from the EEE evening routine (runs on listed dates only).',
                'status' => 'approved',
                'acad_approved_by' => $acad?->id, 'acad_approved_at' => now(),
            ]);
            $count++;
        }
        $this->command?->info("EEEE: {$count} dated Saturday lab sessions stored as approved bookings.");
    }
}
