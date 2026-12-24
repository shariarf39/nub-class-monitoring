<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ClassSchedule;
use App\Models\Department;
use App\Models\Room;
use App\Models\Semester;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ApplicationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        // a date inside Fall 2026 that is in the future relative to "today" in tests
        Carbon::setTestNow('2026-10-01 09:00:00');
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_seed_imported_real_routines(): void
    {
        $cse = Department::where('code', 'CSE')->first();
        $ecse = Department::where('code', 'ECSE')->first();
        // 2 Bangla service classes CSE also lists are kept once, under Bangla
        $this->assertSame(416, ClassSchedule::where('department_id', $cse->id)->count());
        $this->assertSame(251, ClassSchedule::where('department_id', $ecse->id)->count());
        // nothing is taught in the Friday Jumu'ah break: merged cells across it are split in two
        // (M.Pharm's own routine sets 11:45-1:15 and 2:00-3:30 on Friday and is kept as published)
        $mpharm = Department::where('code', 'MPHARM')->value('id');
        $this->assertSame(0, ClassSchedule::where('day', 'FRI')->where('department_id', '!=', $mpharm)->where('start_time', '<', '14:10:00')->where('end_time', '>', '13:00:00')->count());
        $this->assertSame(4, ClassSchedule::where('day', 'FRI')->where('department_id', $mpharm)->where('start_time', '<', '14:10:00')->where('end_time', '>', '13:00:00')->count());
        $this->assertSame(13, ClassSchedule::where('department_id', $ecse->id)->where('start_time', '14:10:00')->where('end_time', '15:00:00')->where('week_pattern', 'all')->count());
        // every routine from the zip is loaded
        // CE / ME Friday diploma batches belong to CEME; BTX day and EBTX (Friday) come from the Textile PDFs
        foreach (['EEE' => 78, 'EEEE' => 313, 'CE' => 32, 'ME' => 35, 'CEME' => 119, 'BTX' => 145, 'EBTX' => 238, 'BBA' => 196, 'MPHARM' => 9, 'LLB' => 166, 'LLM' => 7, 'ELL' => 258, 'BANGLA' => 94, 'BPH' => 124] as $code => $n) {
            $this->assertSame($n, ClassSchedule::whereHas('department', fn ($q) => $q->where('code', $code))->count(), $code);
        }
        $this->assertSame(39, Booking::where('status', 'approved')->count()); // EEE evening Saturday labs
        // only rooms that the routines name but the room list lacks are auto-created
        $this->assertEqualsCanonicalizing(['106 (MB)', '111 (TB)'],
            Room::where('notes', 'like', 'Auto-created%')->get()->map->label()->all());
        // ECSE labs use odd/even weeks, merged cells give 100-minute classes
        $this->assertTrue(ClassSchedule::where('department_id', $ecse->id)->where('week_pattern', 'odd')->exists());
        $this->assertTrue(ClassSchedule::where('department_id', $ecse->id)->where('start_time', '08:00:00')->where('end_time', '09:40:00')->exists());
    }

    public function test_nothing_is_public_without_login(): void
    {
        $room = Room::first();
        $dept = Department::where('code', 'BANGLA')->first(); // the department of the department head checked below
        $pages = [
            '/find-room', '/find-room?mode=weekday&day=MON&slot=2', '/find-room?date=2026-10-03&start_time=10:00&end_time=11:00&building=TB',
            '/timetable', '/timetable?day=FRI', '/timetable?date=2026-10-02&department_id='.$dept->id,
            '/rooms/'.$room->id, '/reports/free-slots?day=SUN', '/reports/department/'.$dept->id, '/allocation',
        ];
        $this->get('/login')->assertOk()->assertSee('Sign in');
        foreach (array_merge(['/', '/dashboard', '/analytics', '/schedules'], $pages) as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        // every signed-in role can use the room pages
        foreach (['admin@nub.ac.bd', 'acad@nub.ac.bd', 'vc@nub.ac.bd', 'bangla@nub.ac.bd'] as $email) {
            foreach ($pages as $url) {
                $this->actingAs($this->user($email))->get($url)->assertOk();
            }
        }
        $this->actingAs($this->user('admin@nub.ac.bd'))->get('/allocation')
            ->assertSee('Classroom allocation by department')->assertSee('BANGLA');
        $this->actingAs($this->user('cse@nub.ac.bd'))->get('/')->assertRedirect('/dashboard');
    }

    public function test_every_role_can_open_its_pages(): void
    {
        $common = ['/seat-check', '/seat-check?status=over&type=lab', '/seat-check?status=under&shift=evening&slot=2&q=tex&building=TB', '/seat-check/report', '/seat-check/report?day=FRI&type=classroom', '/teaching-hours', '/teaching-hours?class_type=lab&shift=evening&weeks=14&q=cse', '/teaching-hours/export', '/dashboard', '/allocation', '/analytics?focus=1', '/find-room', '/analytics', '/analytics/export/rooms', '/analytics/export/departments', '/analytics/export/slots'];
        $editor = ['/my-rooms', '/my-rooms?shift=evening&building=TB', '/cancellations', '/cancellations/create', '/schedules', '/schedules/create', '/imports', '/imports/create', '/imports/template', '/bookings', '/bookings/create', '/bookings/approvals', '/imports/1', '/seat-check/students', '/seat-check/upload', '/seat-check/template'];
        $acad = ['/admin/semesters', '/admin/semesters/create', '/admin/rooms', '/admin/rooms/create', '/admin/allocations', '/admin/allocations?building=TB'];
        $super = ['/admin/departments', '/admin/departments/create', '/admin/users', '/admin/users/create', '/admin/time-slots', '/admin/activity', '/admin/activity/export', '/admin/settings'];

        $matrix = [
            'admin@nub.ac.bd' => [array_merge($common, $editor, $acad, $super), []],
            'acad@nub.ac.bd' => [array_merge($common, $editor, $acad), $super],
            'cse@nub.ac.bd' => [array_merge($common, $editor), array_merge($acad, $super)],
            'vc@nub.ac.bd' => [['/analytics', '/analytics/export/rooms', '/seat-check', '/teaching-hours'], array_merge(['/schedules', '/imports/create', '/seat-check/students', '/seat-check/upload'], $acad, $super)],
        ];

        foreach ($matrix as $email => [$allowed, $denied]) {
            $u = $this->user($email);
            foreach ($allowed as $url) {
                $this->actingAs($u)->get($url)->assertOk();
            }
            foreach ($denied as $url) {
                $this->actingAs($u)->get($url)->assertForbidden();
            }
        }
        $this->actingAs($this->user('vc@nub.ac.bd'))->get('/dashboard')->assertRedirect('/analytics');
    }

    public function test_department_admin_cannot_touch_other_departments(): void
    {
        $eee = $this->user('eee@nub.ac.bd');
        $cseClass = ClassSchedule::whereHas('department', fn ($q) => $q->where('code', 'CSE'))->first();
        $this->actingAs($eee)->get("/schedules/{$cseClass->id}/edit")->assertForbidden();
        $this->actingAs($eee)->delete("/schedules/{$cseClass->id}")->assertForbidden();
        $this->actingAs($eee)->get('/imports/1')->assertForbidden();
    }

    public function test_manual_class_entry_detects_room_clash(): void
    {
        $cse = $this->user('cse@nub.ac.bd');
        $existing = ClassSchedule::with('department')->whereHas('department', fn ($q) => $q->where('code', 'CSE'))->first();
        $payload = [
            'semester_id' => $existing->semester_id, 'department_id' => $existing->department_id, 'room_id' => $existing->room_id,
            'day' => $existing->day, 'start_time' => substr($existing->start_time, 0, 5), 'end_time' => substr($existing->end_time, 0, 5),
            'course_code' => 'CSE 9999', 'section' => 'Z', 'faculty' => 'TST', 'class_type' => 'theory', 'week_pattern' => 'all',
        ];
        $this->actingAs($cse)->post('/schedules', $payload)->assertSessionHasErrors('room_id');
        $this->actingAs($cse)->post('/schedules', $payload + ['allow_clash' => 1])->assertRedirect();
        $this->assertDatabaseHas('class_schedules', ['course_code' => 'CSE 9999']);
    }

    public function test_flat_template_upload_imports_and_rolls_back(): void
    {
        $cse = $this->user('cse@nub.ac.bd');
        $dept = Department::where('code', 'CSE')->first();
        $csv = "day,start_time,end_time,room,course_code,section,faculty,class_type,week_pattern\n"
            ."Thursday,16:00,17:20,618 (MB),CSE 1234,9Z,ABC,theory,all\n"
            ."Thursday,16:00,17:20,999 (MB),CSE 1235,9Y,ABC,theory,all\n"
            ."Funday,16:00,17:20,618 (MB),CSE 1236,9X,ABC,theory,all\n";
        $file = UploadedFile::fake()->createWithContent('routine.csv', $csv);

        $res = $this->actingAs($cse)->post('/imports', [
            'semester_id' => Semester::active()->id, 'department_id' => $dept->id, 'format' => 'auto', 'file' => $file,
        ]);
        $res->assertRedirect();
        $batch = \App\Models\ImportBatch::latest('id')->first();
        $this->assertSame('flat', $batch->format);
        $this->assertSame(2, $batch->rows_imported);
        $this->assertSame(1, $batch->rows_skipped);
        $this->assertTrue(Room::where('number', '999')->exists()); // unknown room auto-created + warned
        $this->assertSame(416, ClassSchedule::where('department_id', $dept->id)->count() - 2); // replace not ticked

        // the activity log has one line for the upload, not one per class
        $this->assertSame(1, \App\Models\ActivityLog::where('action', 'imported')->where('subject_id', $batch->id)->count());
        $this->assertSame(0, \App\Models\ActivityLog::where('action', 'created')->count());
        $this->assertStringContainsString('2 classes, 1 cells skipped', \App\Models\ActivityLog::where('action', 'imported')->value('description'));

        $this->actingAs($cse)->delete("/imports/{$batch->id}")->assertRedirect('/imports');
        $this->assertSame(416, ClassSchedule::where('department_id', $dept->id)->count());
        $this->assertSame(1, \App\Models\ActivityLog::where('description', 'like', 'Rolled back routine upload routine.csv (CSE): 2 classes removed')->count());
    }

    public function test_activity_log_records_who_did_what_and_only_super_admin_sees_it(): void
    {
        $this->assertSame(0, \App\Models\ActivityLog::count()); // seeding is not logged

        // sign-in: a wrong password, then the right one
        $this->post('/login', ['email' => 'cse@nub.ac.bd', 'password' => 'wrong'])->assertSessionHasErrors();
        $this->post('/login', ['email' => 'cse@nub.ac.bd', 'password' => 'password'])->assertRedirect();
        $cse = $this->user('cse@nub.ac.bd');
        $this->assertDatabaseHas('activity_logs', ['action' => 'login_failed', 'subject_id' => $cse->id, 'description' => 'Failed sign-in for cse@nub.ac.bd (wrong password)']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'login', 'user_id' => $cse->id, 'user_role' => 'dept_admin']);

        // a department head deletes one class: the log keeps what it was
        $class = ClassSchedule::where('department_id', $cse->departments->first()->id)->with('room')->first();
        $this->actingAs($cse)->delete("/schedules/{$class->id}")->assertRedirect();
        $del = \App\Models\ActivityLog::where('action', 'deleted')->where('subject_type', 'ClassSchedule')->first();
        $this->assertSame($cse->id, $del->user_id);
        $this->assertStringContainsString($class->course_code, $del->description);
        $this->assertSame($class->room_id, $del->changes['_old']['room_id']);

        // the super admin changes a room: old and new values are kept
        $admin = $this->user('admin@nub.ac.bd');
        $room = Room::where('number', '401')->first();
        $this->actingAs($admin)->put("/admin/rooms/{$room->id}", [
            'number' => $room->number, 'building' => $room->building, 'capacity' => 99, 'type' => $room->type, 'is_active' => 1,
        ])->assertRedirect();
        $upd = \App\Models\ActivityLog::where('action', 'updated')->where('subject_type', 'Room')->first();
        $this->assertSame([$room->capacity, 99], $upd->changes['capacity']);

        // a password change is logged without the password
        $this->actingAs($admin)->put("/admin/users/{$cse->id}", [
            'name' => $cse->name, 'email' => $cse->email, 'role' => $cse->role, 'password' => 'new-secret-123', 'password_confirmation' => 'new-secret-123',
            'departments' => $cse->departments->pluck('id')->all(), 'is_active' => 1,
        ]);
        $pw = \App\Models\ActivityLog::where('subject_type', 'User')->where('action', 'updated')->latest('id')->first();
        $this->assertNotNull($pw);
        $this->assertSame(['(hidden)', '(changed)'], $pw->changes['password']);
        $this->assertStringNotContainsString('new-secret', json_encode(\App\Models\ActivityLog::all()->toArray()));

        // only the super admin sees the page, with filters and export
        $this->actingAs($admin)->get('/admin/activity')->assertOk()->assertSee('Failed sign-in for cse@nub.ac.bd')->assertSee('Deleted class');
        $this->actingAs($admin)->get('/admin/activity?action=login_failed')->assertOk()->assertSee('Failed sign-in')->assertDontSee('Deleted class');
        $this->actingAs($admin)->get('/admin/activity/export?subject=Room')->assertOk()->assertDownload();
        foreach (['acad@nub.ac.bd', 'vc@nub.ac.bd', 'cse@nub.ac.bd'] as $email) {
            $this->actingAs($this->user($email))->get('/admin/activity')->assertForbidden();
        }
    }

    public function test_booking_workflow_department_to_acad_first_come_first_served(): void
    {
        $cse = $this->user('cse@nub.ac.bd');
        $eee = $this->user('eee@nub.ac.bd');
        $acad = $this->user('acad@nub.ac.bd');
        $room = Room::where('number', '318')->where('building', 'TB')->first();
        $date = '2026-10-08'; // Thursday
        $base = ['room_id' => $room->id, 'date' => $date, 'start_time' => '16:00', 'end_time' => '17:20', 'purpose' => 'seminar', 'title' => 'Seminar'];

        $this->actingAs($cse)->post('/bookings', $base + ['department_id' => Department::where('code', 'CSE')->value('id')])->assertRedirect();
        $this->actingAs($eee)->post('/bookings', $base + ['department_id' => Department::where('code', 'EEE')->value('id')])->assertRedirect();
        [$first, $second] = Booking::where('room_id', $room->id)->whereDate('date', $date)->orderBy('id')->get()->all();
        $this->assertSame('pending_acad', $first->status);

        // department admin cannot approve its own request, and cannot book for another department
        $this->actingAs($cse)->post("/bookings/{$first->id}/approve")->assertForbidden();
        $this->actingAs($cse)->post('/bookings', $base + ['department_id' => Department::where('code', 'EEE')->value('id')])->assertSessionHasErrors('department_id');

        // FCFS: the later request cannot jump the queue
        $this->actingAs($acad)->post("/bookings/{$second->id}/approve")->assertSessionHasErrors('booking');
        $this->actingAs($acad)->post("/bookings/{$first->id}/approve")->assertRedirect();
        $this->assertSame('approved', $first->fresh()->status);
        $this->assertSame('rejected', $second->fresh()->status);

        // the slot is now taken for that date
        $this->actingAs($eee)->post('/bookings', $base + ['department_id' => Department::where('code', 'EEE')->value('id')])->assertSessionHasErrors('room_id');
        $this->actingAs($eee)->get("/find-room?date={$date}&start_time=16:00&end_time=17:20&building=TB")->assertOk()->assertSee('Booked');
        $this->actingAs($eee)->get("/timetable?date={$date}&building=TB")->assertOk()->assertSee('Seminar');
    }

    public function test_acad_booking_needs_department_approval(): void
    {
        $acad = $this->user('acad@nub.ac.bd');
        $cse = $this->user('cse@nub.ac.bd');
        $room = Room::where('number', '318')->where('building', 'TB')->first();
        $this->actingAs($acad)->post('/bookings', [
            'room_id' => $room->id, 'department_id' => Department::where('code', 'CSE')->value('id'), 'date' => '2026-10-08',
            'start_time' => '14:30', 'end_time' => '15:50', 'purpose' => 'exam', 'title' => 'Mid-term',
        ])->assertRedirect();
        $b = Booking::latest('id')->first();
        $this->assertSame('pending_department', $b->status);
        $this->actingAs($acad)->post("/bookings/{$b->id}/approve")->assertForbidden();
        $this->actingAs($cse)->post("/bookings/{$b->id}/approve")->assertRedirect();
        $this->assertSame('approved', $b->fresh()->status);
    }

    public function test_cannot_book_over_a_scheduled_class(): void
    {
        $cse = $this->user('cse@nub.ac.bd');
        $class = ClassSchedule::where('day', 'SAT')->where('week_pattern', 'all')->first();
        // next Saturday in the semester
        $this->actingAs($cse)->post('/bookings', [
            'room_id' => $class->room_id, 'department_id' => Department::where('code', 'CSE')->value('id'), 'date' => '2026-10-03',
            'start_time' => substr($class->start_time, 0, 5), 'end_time' => substr($class->end_time, 0, 5),
            'purpose' => 'meeting', 'title' => 'Meeting',
        ])->assertSessionHasErrors('room_id');
    }

    public function test_new_semester_copies_allocations_and_analytics_handles_empty(): void
    {
        $admin = $this->user('admin@nub.ac.bd');
        $fall = Semester::active();
        $this->actingAs($admin)->post('/admin/semesters', [
            'term' => 'Spring', 'year' => 2027, 'start_date' => '2027-01-16', 'end_date' => '2027-05-15', 'copy_from' => $fall->id,
        ])->assertRedirect();
        $spring = Semester::where('name', 'Spring 2027')->first();
        $this->assertSame($fall->allocations()->count(), $spring->allocations()->count());
        $this->actingAs($admin)->post('/semester/switch', ['semester_id' => $spring->id]);
        $this->actingAs($admin)->get('/analytics')->assertOk();
        $this->actingAs($admin)->get('/timetable')->assertOk();
    }

    public function test_cancelled_class_frees_its_room_for_that_date_only(): void
    {
        $cse = $this->user('cse@nub.ac.bd');
        $eee = $this->user('eee@nub.ac.bd');
        $acad = $this->user('acad@nub.ac.bd');
        $class = ClassSchedule::whereHas('department', fn ($q) => $q->where('code', 'CSE'))
            ->where('day', 'TUE')->where('week_pattern', 'all')->orderBy('id')->first();
        $date = '2026-10-06'; // Tuesday
        $slot = ['start_time' => substr($class->start_time, 0, 5), 'end_time' => substr($class->end_time, 0, 5)];
        $booking = ['room_id' => $class->room_id, 'department_id' => Department::where('code', 'EEE')->value('id'), 'date' => $date,
            'purpose' => 'seminar', 'title' => 'Seminar in a cancelled slot'] + $slot;

        // the room is busy, so it cannot be booked
        $this->actingAs($eee)->post('/bookings', $booking)->assertSessionHasErrors('room_id');

        // another department cannot cancel CSE's class; a wrong weekday is refused
        $this->actingAs($eee)->post('/cancellations', ['date' => $date, 'reason' => 'faculty_leave', 'class_ids' => [$class->id]])->assertForbidden();
        $this->actingAs($cse)->post('/cancellations', ['date' => '2026-10-07', 'reason' => 'faculty_leave', 'class_ids' => [$class->id]])->assertSessionHasErrors('class_ids');

        $this->actingAs($cse)->get('/cancellations/create?class_schedule_id='.$class->id.'&date='.$date)->assertOk()->assertSee($class->course_code);
        $this->actingAs($cse)->post('/cancellations', ['date' => $date, 'reason' => 'faculty_leave', 'class_ids' => [$class->id]])->assertRedirect();
        $x = \App\Models\ClassCancellation::firstOrFail();

        // that date: room free, timetable shows the cancelled chip, booking is allowed
        $free = app(\App\Services\AvailabilityService::class)->search(\App\Models\Semester::active(), 'TUE',
            \App\Support\Time::toMinutes($slot['start_time']), \App\Support\Time::toMinutes($slot['end_time']), \Carbon\Carbon::parse($date));
        $this->assertTrue($free['free']->contains(fn ($r) => $r->id === $class->room_id));
        $this->actingAs($acad)->get('/timetable?date='.$date)->assertOk()->assertSee('cancelled');
        // the next Tuesday the class runs as usual
        $this->actingAs($eee)->post('/bookings', array_merge($booking, ['date' => '2026-10-13']))->assertSessionHasErrors('room_id');

        $this->actingAs($eee)->post('/bookings', $booking)->assertRedirect()->assertSessionHasNoErrors();
        $b = Booking::where('title', 'Seminar in a cancelled slot')->firstOrFail();
        $this->actingAs($acad)->post("/bookings/{$b->id}/approve")->assertRedirect();

        // restoring is refused while the room is booked; ACAD sees it in lists and analytics
        $this->actingAs($cse)->delete('/cancellations/'.$x->id)->assertSessionHas('error');
        $this->actingAs($acad)->get('/cancellations')->assertOk()->assertSee($class->course_code);
        $this->actingAs($acad)->get('/analytics?focus='.$class->department_id)->assertOk()
            ->assertSee('Department slot frequency')->assertSee('Class cancellations this semester')->assertSee('Faculty on leave');

        $this->actingAs($eee)->post("/bookings/{$b->id}/cancel")->assertRedirect();
        $this->actingAs($cse)->delete('/cancellations/'.$x->id)->assertSessionHas('success');
        $this->assertSame(0, \App\Models\ClassCancellation::count());
    }

    public function test_many_classes_can_be_added_at_once_with_clash_checks(): void
    {
        $cse = $this->user('cse@nub.ac.bd');
        $dept = Department::where('code', 'CSE')->first();
        $sem = \App\Models\Semester::active();
        $taken = ClassSchedule::where('department_id', $dept->id)->where('week_pattern', 'all')->orderBy('id')->first();
        $freeRoom = \App\Models\Room::where('number', '106')->where('building', 'MB')->first(); // only LLM uses it
        $row = fn ($day, $s, $e, $room, $course, $sec, $fac) => ['day' => $day, 'start_time' => $s, 'end_time' => $e, 'room_id' => $room,
            'course_code' => $course, 'section' => $sec, 'faculty' => $fac, 'class_type' => 'theory', 'week_pattern' => 'all'];
        $base = ['semester_id' => $sem->id, 'department_id' => $dept->id];
        $before = ClassSchedule::count();

        // one row clashes with an existing class -> nothing is saved
        $bad = $base + ['rows' => [
            $row('SUN', '08:00', '09:20', $freeRoom->id, 'cse 9001', '1z', 'abc'),
            $row($taken->day, substr($taken->start_time, 0, 5), substr($taken->end_time, 0, 5), $taken->room_id, 'CSE 9002', '1Z', 'XYZ'),
        ]];
        $this->actingAs($cse)->post('/schedules', $bad)->assertSessionHasErrors('rows.1.room_id');
        $this->assertSame($before, ClassSchedule::count());

        // two rows in the same room at the same time clash with each other
        $self = $base + ['rows' => [$row('SUN', '08:00', '09:20', $freeRoom->id, 'CSE 9001', '1Z', 'ABC'), $row('SUN', '08:30', '09:20', $freeRoom->id, 'CSE 9003', '2Z', 'DEF')]];
        $this->actingAs($cse)->post('/schedules', $self)->assertSessionHasErrors('rows.1.room_id');

        // live check reports it; room options mark the room busy for the taken slot
        $json = $this->actingAs($cse)->postJson('/schedules/check', $bad)->assertOk()->json('rows');
        $this->assertEmpty($json[0]['room']);
        $this->assertNotEmpty($json[1]['room']);
        $opts = collect($this->actingAs($cse)->getJson('/schedules/room-options?'.http_build_query(['semester_id' => $sem->id, 'department_id' => $dept->id,
            'day' => $taken->day, 'start_time' => substr($taken->start_time, 0, 5), 'end_time' => substr($taken->end_time, 0, 5)]))->assertOk()->json());
        $this->assertFalse($opts->firstWhere('id', $taken->room_id)['free']);
        $this->assertTrue($opts->first()['own']);

        // a good batch (with one blank row that is ignored) saves every class
        $good = $base + ['rows' => [
            $row('SUN', '08:00', '09:20', $freeRoom->id, 'cse 9001', '1z', 'abc'),
            $row('MON', '08:00', '09:20', $freeRoom->id, 'CSE 9001', '1Z', 'ABC'),
            $row('TUE', '08:00', '09:20', $freeRoom->id, 'CSE 9001', '1Z', 'ABC'),
            ['day' => 'SAT', 'class_type' => 'theory', 'week_pattern' => 'all'],
        ]];
        $this->actingAs($cse)->get('/schedules/create')->assertOk()->assertSee('Paste from Excel');
        $this->actingAs($cse)->post('/schedules', $good)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($before + 3, ClassSchedule::count());
        $this->assertDatabaseHas('class_schedules', ['course_code' => 'CSE 9001', 'section' => '1Z', 'faculty' => 'ABC', 'day' => 'MON']);

        // another department's admin cannot add CSE classes
        $this->actingAs($this->user('eee@nub.ac.bd'))->post('/schedules', $good)->assertForbidden();
    }

    public function test_routine_can_be_viewed_every_way_and_exported(): void
    {
        $vc = $this->user('vc@nub.ac.bd');
        $c = ClassSchedule::with('department')->whereHas('department', fn ($q) => $q->where('code', 'CSE'))->whereNotNull('faculty')->first();
        $base = ['department_id' => $c->department_id];
        $urls = [
            ['view' => 'department'] + $base,
            ['view' => 'department', 'layout' => 'list'] + $base,
            ['view' => 'section', 'section' => $c->section] + $base,
            ['view' => 'faculty', 'faculty' => $c->faculty] + $base,
            ['view' => 'room', 'room_id' => $c->room_id],
            ['view' => 'course', 'course' => $c->course_code, 'all_departments' => 1] + $base,
            ['view' => 'day', 'day' => $c->day] + $base,
        ];
        foreach ($urls as $q) {
            $this->actingAs($vc)->get('/routine?'.http_build_query($q))->assertOk()->assertSee($c->course_code);
            $res = $this->actingAs($vc)->get('/routine/export?'.http_build_query($q))->assertOk();
            $this->assertStringContainsString('spreadsheetml', $res->headers->get('Content-Type'));
        }
        $this->actingAs($vc)->get('/routine?view=section')->assertOk()->assertSee('Choose a section');
        $this->actingAs($vc)->get('/now')->assertOk()->assertSee('Running now');
        $this->actingAs($vc)->get('/now?at=2026-10-06T10:00')->assertOk()->assertSee($c->department->code);
    }

    public function test_exam_routine_blocks_rooms_and_can_cancel_classes(): void
    {
        $cse = $this->user('cse@nub.ac.bd');
        $eee = $this->user('eee@nub.ac.bd');
        $vc = $this->user('vc@nub.ac.bd');
        $sem = Semester::active();
        $cseId = Department::where('code', 'CSE')->value('id');
        $class = ClassSchedule::where('department_id', $cseId)->where('day', 'TUE')->where('week_pattern', 'all')->orderBy('id')->first();
        $date = '2026-10-06'; // Tuesday
        $s = substr($class->start_time, 0, 5);
        $e = substr($class->end_time, 0, 5);
        $row = ['date' => $date, 'start_time' => $s, 'end_time' => $e, 'room_id' => $class->room_id, 'course_code' => 'cse 1101',
            'section' => '1a', 'students' => 30, 'invigilators' => 'tas, mlk'];
        $base = ['semester_id' => $sem->id, 'department_id' => $cseId, 'exam_type' => 'mid'];

        // other departments cannot add CSE exams; a class in the room blocks it unless cancelled
        $this->actingAs($eee)->post('/exams', $base + ['rows' => [$row]])->assertForbidden();
        $this->actingAs($cse)->post('/exams', $base + ['rows' => [$row]])->assertSessionHasErrors('rows.0.room_id');
        // a section cannot sit two exams at once, in the same list
        $this->actingAs($cse)->post('/exams', $base + ['cancel_classes' => 1, 'rows' => [$row, array_merge($row, ['course_code' => 'CSE 1103', 'room_id' => Room::where('id', '!=', $class->room_id)->value('id')])]])
            ->assertSessionHasErrors('rows.1.section');

        $this->actingAs($cse)->post('/exams', $base + ['cancel_classes' => 1, 'rows' => [$row, ['course_code' => '']]])->assertRedirect()->assertSessionHasNoErrors();
        $exam = \App\Models\ExamSchedule::firstOrFail();
        $this->assertSame('CSE 1101', $exam->course_code);
        $this->assertSame(['TAS', 'MLK'], $exam->invigilatorList());
        $this->assertTrue(\App\Models\ClassCancellation::where('class_schedule_id', $class->id)->where('reason', 'exam')->exists());

        // the room is taken by the exam: not free, not bookable, shown in timetable
        $free = app(\App\Services\AvailabilityService::class)->search($sem, 'TUE', \App\Support\Time::toMinutes($s), \App\Support\Time::toMinutes($e), Carbon::parse($date));
        $this->assertFalse($free['free']->contains(fn ($r) => $r->id === $class->room_id));
        $this->actingAs($eee)->post('/bookings', ['room_id' => $class->room_id, 'department_id' => Department::where('code', 'EEE')->value('id'),
            'date' => $date, 'start_time' => $s, 'end_time' => $e, 'purpose' => 'seminar', 'title' => 'x'])->assertSessionHasErrors('room_id');
        $this->actingAs($vc)->get('/timetable?date='.$date)->assertOk()->assertSee('CSE 1101');

        // another exam in the same room and time is refused
        $this->actingAs($this->user('acad@nub.ac.bd'))->post('/exams', ['semester_id' => $sem->id, 'department_id' => Department::where('code', 'EEE')->value('id'),
            'exam_type' => 'mid', 'rows' => [array_merge($row, ['course_code' => 'EEE 2201', 'section' => 'A'])]])->assertSessionHasErrors('rows.0.room_id');

        // everyone can read it; list, export
        $this->actingAs($vc)->get('/exams')->assertOk()->assertSee('CSE 1101')->assertSee('TAS, MLK');
        $this->actingAs($vc)->get('/exams?exam_type=final')->assertOk()->assertDontSee('CSE 1101')->assertSee('Final exam routine');
        $this->assertStringContainsString('spreadsheetml', $this->actingAs($vc)->get('/exams/export')->headers->get('Content-Type'));
        $this->actingAs($vc)->get('/exams/create')->assertForbidden();
        $this->actingAs($cse)->get('/exams/create')->assertOk()->assertSee('Add exams');

        $this->actingAs($eee)->delete('/exams/'.$exam->id)->assertForbidden();
        $this->actingAs($cse)->delete('/exams/'.$exam->id)->assertRedirect();
        $this->assertSame(0, \App\Models\ExamSchedule::count());
    }

    public function test_all_departments_master_routine_and_idle_capacity(): void
    {
        $vc = $this->user('vc@nub.ac.bd');
        $sunday = ClassSchedule::where('day', 'SUN')->count();
        $res = $this->actingAs($vc)->get('/routine?view=master&day=SUN')->assertOk()
            ->assertSee('All departments — Sunday master routine')->assertSee('Idle room-slots')->assertSee('Colour key');
        $this->assertSame($sunday, $res->viewData('classes')->count());
        $this->assertGreaterThan(5, $res->viewData('master')['departments']->count()); // many departments merged together
        $this->actingAs($vc)->get('/routine?view=master&day=FRI&building=TB')->assertOk()->assertSee('Textile Building (TB)');

        $xlsx = $this->actingAs($vc)->get('/routine/export?view=master')->assertOk();
        $tmp = tempnam(sys_get_temp_dir(), 'mst');
        file_put_contents($tmp, $xlsx->streamedContent());
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmp);
        $this->assertSame(['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Colour key', 'All classes'], $book->getSheetNames());
        $this->assertSame(ClassSchedule::count() + 1, $book->getSheetByName('All classes')->getHighestDataRow());
        @unlink($tmp);

        // used + idle = total, for the university and for one department's own rooms
        $this->actingAs($vc)->get('/analytics')->assertOk()->assertSee('Room capacity: used vs idle')->assertSee('Idle (unused)');
        $cse = Department::where('code', 'CSE')->first();
        $stats = app(\App\Services\AnalyticsService::class)->build(\App\Models\Semester::current(), ['department_id' => $cse->id]);
        $row = $stats['departments']->first();
        $this->assertGreaterThan(0, $row['window_cells']);
        $this->assertEqualsWithDelta($row['window_cells'], $row['own_used'] + $row['other_used'] + $row['idle_allocated'], 1.0);
        $this->actingAs($this->user('cse@nub.ac.bd'))->get('/dashboard')->assertOk()->assertSee('Used by CSE')->assertSee('Used by other depts');
    }

    public function test_dashboards_filter_by_department_dates_building_type_and_shift(): void
    {
        $sem = Semester::current();
        $cse = Department::where('code', 'CSE')->first();
        $svc = app(\App\Services\DateCapacityService::class);
        $week = [\Carbon\Carbon::parse('2026-10-03'), \Carbon\Carbon::parse('2026-10-09')]; // Sat–Fri inside the term

        // a real week of CSE matches its typical week (CSE has no odd/even labs)
        $weekly = app(\App\Services\AnalyticsService::class)->build($sem, ['department_id' => $cse->id])['departments']->first();
        $dated = $svc->build($sem, ...$week + [2 => ['department_id' => $cse->id]]);
        $this->assertSame($weekly['window_cells'], $dated['totals']['total']);
        $this->assertSame((int) round($weekly['own_used']), $dated['totals']['own']);
        $this->assertSame($dated['totals']['total'], $dated['totals']['own'] + $dated['totals']['other'] + $dated['totals']['idle']);

        // cancelling a class on a date frees that room-slot on that date only
        $class = ClassSchedule::where('department_id', $cse->id)->where('day', 'SUN')->where('week_pattern', 'all')->firstOrFail();
        \App\Models\ClassCancellation::create(['semester_id' => $sem->id, 'class_schedule_id' => $class->id, 'department_id' => $cse->id,
            'room_id' => $class->room_id, 'date' => '2026-10-04', 'reason' => 'holiday', 'cancelled_by' => $this->user('acad@nub.ac.bd')->id]);
        $after = $svc->build($sem, ...$week + [2 => ['department_id' => $cse->id]]);
        $this->assertSame(1, $after['totals']['cancelled']);
        $this->assertLessThan($dated['totals']['own'], $after['totals']['own']);
        $this->assertSame($dated['dates']['2026-10-05']['own'], $after['dates']['2026-10-05']['own']);

        // shift / building / room-type filters narrow the slots and rooms
        $day = $svc->build($sem, ...$week + [2 => ['shift' => 'day', 'building' => 'TB', 'type' => 'classroom']]);
        $this->assertSame(6, $day['slots']->count());
        $this->assertSame(Room::where('is_active', true)->where('building', 'TB')->where('type', 'classroom')->count(), $day['rooms']);

        // every portal shows the filter bar and honours the filters
        $q = '?from=2026-10-03&to=2026-10-09&building=TB&type=classroom&shift=day';
        $this->actingAs($this->user('admin@nub.ac.bd'))->get('/dashboard'.$q.'&department_id='.$cse->id)->assertOk()
            ->assertSee('Typical week (routine)')->assertSee('Date by date')->assertSee('03 Oct 2026 – 09 Oct 2026');
        $this->actingAs($this->user('vc@nub.ac.bd'))->get('/analytics'.$q)->assertOk()->assertSee('Date by date')->assertSee('Sat, 03 Oct');
        $eee = Department::where('code', 'EEE')->first();
        $res = $this->actingAs($this->user('cse@nub.ac.bd'))->get('/dashboard'.$q.'&department_id='.$eee->id)->assertOk();
        $this->assertSame($cse->id, $res->viewData('f')['department_id']); // a department head cannot switch to another department
        $this->actingAs($this->user('cse@nub.ac.bd'))->get('/reports/department/'.$cse->id.$q)->assertOk()->assertSee('Date by date');
    }

    public function test_idle_capacity_explains_where_the_idle_is_and_allocations_follow_the_routines(): void
    {
        $alloc = fn ($num, $shift) => \App\Models\RoomAllocation::where('shift', $shift)
            ->whereHas('room', fn ($q) => $q->where('number', $num)->where('building', 'MB'))->first()->department->code;
        $this->assertSame('MPHARM', $alloc('625', 'evening'));
        $this->assertSame('CE', $alloc('621', 'day'));
        $this->assertSame('ME', $alloc('626', 'day'));

        // CSE's routine has nothing at 8:00 except one class in a room it does not own
        $this->actingAs($this->user('cse@nub.ac.bd'))->get('/dashboard')->assertOk()
            ->assertSee('Where is the idle?')->assertSee('209/210 · 100%')->assertSee('not missing data');
    }

    public function test_capacity_splits_classrooms_and_labs_and_core_hours_and_free_lists_keep_labs_apart(): void
    {
        $sem = \App\Models\Semester::where('is_active', true)->first();
        $cse = Department::where('code', 'CSE')->first();
        $b = app(\App\Services\AnalyticsService::class)->build($sem, ['department_id' => $cse->id])['departments']->first()['breakdown'];
        $this->assertSame(['classroom' => 28, 'lab' => 7, 'all' => 35], $b['rooms']); // 411 (MB), the contest lab, is removed
        // all slots: 35 rooms x 6 slots x 6 days; without 8:00 and 4:00: 35 x 4 x 6
        $this->assertSame(['total' => 1260, 'own' => 414.0, 'other' => 1.0, 'idle' => 845], $b['all']['all']);
        $this->assertSame(['total' => 840, 'own' => 405.0, 'other' => 1.0, 'idle' => 434], $b['all']['core']);
        $this->assertSame(['total' => 672, 'own' => 318.0, 'other' => 1.0, 'idle' => 353], $b['classroom']['core']);
        // the same numbers on real dates (one Saturday–Thursday week)
        $d = app(\App\Services\DateCapacityService::class)->build($sem, \Carbon\Carbon::parse('2026-12-19'), \Carbon\Carbon::parse('2026-12-24'), ['department_id' => $cse->id]);
        $this->assertSame(353, $d['departments']->first()['breakdown']['classroom']['core']['idle']);

        $u = $this->user('cse@nub.ac.bd');
        $this->actingAs($u)->get('/dashboard')->assertOk()
            ->assertSee('Without first &amp; last slot', false)
            ->assertSee('<div class="classroom"><span>Classrooms</span><span><b>672</b></span></div>', false)
            ->assertSee('<div class="lab"><span>Labs</span><span><b>81</b><span class="pct">48%</span></span></div>', false);
        $this->actingAs($u)->get('/now?at=2026-12-22T11:30')->assertOk()
            ->assertSee('Free classrooms right now')->assertSee('Free labs right now');
        $this->actingAs($u)->get('/find-room?date=2026-12-22&start_time=11:00&end_time=12:20')->assertOk()
            ->assertSee('Free classrooms')->assertSee('Free labs');
        $this->actingAs($u)->get('/reports/free-slots?date=2026-12-22')->assertOk()
            ->assertSee('Free classrooms')->assertSee('labs free');
        // a room-type filter shows only that type: no "0 labs" when classrooms are chosen
        $this->actingAs($u)->get('/find-room?date=2026-12-22&start_time=13:00&end_time=14:20&type=classroom')->assertOk()
            ->assertSee('of 105 classrooms')->assertDontSee('Free labs')->assertDontSee('purple edge = lab');
        $this->actingAs($u)->get('/find-room?date=2026-12-22&start_time=13:00&end_time=14:20&type=lab')->assertOk()
            ->assertSee('of 42 labs')->assertDontSee('Free classrooms');
        $this->actingAs($u)->get('/reports/free-slots?date=2026-12-22&type=classroom')->assertOk()
            ->assertSee('classrooms free')->assertDontSee('Free labs')->assertDontSee('labs free');
        $this->actingAs($u)->get('/analytics')->assertOk()->assertSee('kpi-split', false);
    }

    public function test_friday_jumuah_break_is_not_a_slot_and_evening_hours_start_at_530(): void
    {
        $sem = \App\Models\Semester::where('is_active', true)->first();
        $a = app(\App\Services\AnalyticsService::class);
        $slot4 = \App\Models\TimeSlot::where('label', 'Slot 4')->first();
        $this->assertTrue(\App\Support\Breaks::isBreak('FRI', $slot4));
        $this->assertFalse(\App\Support\Breaks::isBreak('SAT', $slot4));

        // whole university: 147 rooms (411 MB removed) x (6 days x 6 day slots + Friday's 6 slots to 6:50 PM),
        // plus the Friday room-slots after 6:50 PM where a class is actually held (never idle)
        $u = $a->build($sem, []);
        $eveIds = \App\Models\TimeSlot::where('shift', 'evening')->pluck('id')->all();
        $afterUsed = (int) round(collect($u['heatmap']['cells'])->flatten(1)
            ->filter(fn ($c) => $c['day'] === 'FRI' && in_array($c['slot'], ['Evening 2', 'Evening 3'], true))->sum('occupied'));
        $this->assertSame(39, $afterUsed);
        // Saturday – Thursday after 5:20 PM is not counted at all, even where the routine lists a class (EEEE, Wednesday)
        foreach (['SAT', 'WED'] as $day) {
            foreach ($eveIds as $id) {
                $this->assertSame(\App\Support\Hours::NOT_COUNTED, $u['heatmap']['cells'][$day][$id]['break'] ?? null);
            }
        }
        // 147 rooms x (6 days x 6 day slots + Friday's 6 slots to 6:50 PM) + used-only room-slots
        $this->assertSame(147 * 42 + $afterUsed, $u['summary']['total_cells']);
        $this->assertNull(Room::where('building', 'MB')->where('number', '411')->first()); // removed: contest lab

        // "Evening" filter: all of Friday (Friday's day slots stay) plus Friday classes after 6:50 PM
        $e = $a->build($sem, ['shift' => 'evening']);
        $this->assertSame(147 * 6 + $afterUsed, $e['summary']['total_cells']);
        // day hours are 6 days (Sat–Thu) x 6 slots, evening is Friday's 8 slots: counted apart, and each filter keeps its part
        $this->assertSame(['day' => 147 * 6 * 6, 'evening' => 147 * 6 + $afterUsed], array_map(fn ($x) => $x['total'], $u['summary']['shifts']));
        $dayOnly = $a->build($sem, ['shift' => 'day']);
        $this->assertSame(147 * 6 * 6, $dayOnly['summary']['total_cells']);
        $this->assertSame('evening programmes', $dayOnly['heatmap']['cells']['FRI'][\App\Models\TimeSlot::where('label', 'Slot 1')->value('id')]['closed']);
        $this->actingAs($this->user('acad@nub.ac.bd'))->get('/analytics')->assertOk()
            ->assertSee('Day shift · Saturday – Thursday')->assertSee('Evening programmes · Friday')->assertSee('147 rooms × 6 days (Sat–Thu) × 6 slots');
        $this->actingAs($this->user('acad@nub.ac.bd'))->get('/analytics?shift=day')->assertOk()->assertDontSee('Evening programmes · Friday')->assertSee('5,292');
        $this->assertSame('day hours', $e['heatmap']['cells']['SAT'][\App\Models\TimeSlot::where('label', 'Slot 1')->value('id')]['closed']);
        $this->assertFalse($e['heatmap']['cells']['FRI'][\App\Models\TimeSlot::where('label', 'Slot 1')->value('id')]['off']);
        $this->actingAs($this->user('acad@nub.ac.bd'))->get('/analytics?shift=evening')->assertOk()
            ->assertSee('Friday free room-slots')->assertSee('until 6:30 PM')->assertSee('after 6:30 PM');
        $this->assertSame('Break', $u['heatmap']['cells']['FRI'][$slot4->id]['level']);

        // an evening department teaches one day a week: Friday's 6 slots to 6:50 PM a room,
        // plus any Friday room-slot after 6:50 PM where it holds a class (counted as used, never idle)
        $ecse = Department::where('code', 'ECSE')->first();
        $r = $a->build($sem, ['department_id' => $ecse->id]);
        $row = $r['departments']->first();
        $this->assertSame(252, $row['window_cells']); // 42 rooms x 6 Friday slots to 6:50 PM
        $this->assertSame(49, $row['idle_allocated']);
        $this->assertSame($row['allocated_rooms'], $row['idle_by_slot'][\App\Models\TimeSlot::where('label', 'Evening 1')->value('id')][1]); // Friday only
        $this->assertTrue($r['heatmap']['cells']['SAT'][\App\Models\TimeSlot::where('label', 'Slot 2')->value('id')]['off']);
        $this->assertSame(\App\Support\Hours::NOT_COUNTED, $r['heatmap']['cells']['SUN'][\App\Models\TimeSlot::where('label', 'Evening 1')->value('id')]['break']);
        // EEEE's Wednesday evening classes are not counted; its Friday classes after 6:50 PM are
        $eeee = $a->build($sem, ['department_id' => Department::where('code', 'EEEE')->value('id')])['departments']->first();
        $this->assertSame(233, $eeee['window_cells']); // 36 x 6 + 17 used on Friday after 6:50 PM
        $this->assertArrayNotHasKey($slot4->id, $row['idle_by_slot']);

        // the same on real dates
        $d = app(\App\Services\DateCapacityService::class)->build($sem, \Carbon\Carbon::parse('2026-12-19'), \Carbon\Carbon::parse('2026-12-25'), ['department_id' => $ecse->id]);
        $this->assertSame($row['window_cells'], $d['departments']->first()['window_cells']);
        $this->assertSame("Jumu'ah break", $d['heatmap']['cells']['2026-12-25'][$slot4->id]['break']);
    }

    public function test_super_admin_chooses_how_late_evening_hours_are_counted(): void
    {
        $sem = \App\Models\Semester::where('is_active', true)->first();
        $ecse = Department::where('code', 'ECSE')->value('id');
        $row = fn () => app(\App\Services\AnalyticsService::class)->build($sem, ['department_id' => $ecse])['departments']->first();
        $this->assertSame('18:50', \App\Support\Hours::eveningUntil()); // default: 6:50 PM
        $this->assertSame([252, 49], [$row()['window_cells'], $row()['idle_allocated']]);

        $admin = $this->user('admin@nub.ac.bd');
        $this->actingAs($admin)->get('/admin/settings')->assertOk()->assertSee('6:50 PM (to the end of Evening 1)')->assertSee('9:30 PM (to the end of Evening 3)');
        foreach (['acad@nub.ac.bd', 'vc@nub.ac.bd', 'cse@nub.ac.bd'] as $email) {
            $this->actingAs($this->user($email))->post('/admin/settings', ['evening_count_until' => '21:30'])->assertForbidden();
        }
        $this->actingAs($admin)->post('/admin/settings', ['evening_count_until' => '25:00'])->assertSessionHasErrors('evening_count_until');

        $this->actingAs($admin)->post('/admin/settings', ['evening_count_until' => '20:20'])->assertRedirect();
        $this->assertSame([294, 91], [$row()['window_cells'], $row()['idle_allocated']]);
        $this->actingAs($admin)->post('/admin/settings', ['evening_count_until' => '21:30'])->assertRedirect();
        $this->assertSame([336, 133], [$row()['window_cells'], $row()['idle_allocated']]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'updated', 'description' => 'Changed counting hours: evening programmes counted until 9:30 PM (was 8:20 PM)']);

        \App\Models\Setting::put('evening_count_until', '18:50');
    }

    public function test_after_520_pm_cannot_be_booked_except_on_friday_and_free_report_shows_evening_apart(): void
    {
        $cse = $this->user('cse@nub.ac.bd');
        $acad = $this->user('acad@nub.ac.bd');
        $room = Room::where('number', '318')->where('building', 'TB')->first();
        $base = ['room_id' => $room->id, 'department_id' => Department::where('code', 'CSE')->value('id'), 'purpose' => 'seminar', 'title' => 'Late seminar'];

        // Thursday: the day ends at 5:20 PM
        $this->actingAs($cse)->post('/bookings', $base + ['date' => '2026-10-08', 'start_time' => '17:30', 'end_time' => '18:50'])->assertSessionHasErrors('end_time');
        $this->actingAs($cse)->post('/bookings', $base + ['date' => '2026-10-08', 'start_time' => '16:00', 'end_time' => '17:40'])->assertSessionHasErrors('end_time');
        // Friday: evening can be booked (room 318 TB is free 19:30 onward)
        $this->actingAs($cse)->post('/bookings', $base + ['date' => '2026-10-09', 'start_time' => '20:00', 'end_time' => '21:00'])->assertSessionHasNoErrors()->assertRedirect();

        // free report: Sat–Thu evening slots in their own card, not bookable; Friday shows the break row
        $this->actingAs($acad)->get('/reports/free-slots?day=TUE')->assertOk()
            ->assertSee('after working hours')->assertSee('Cannot be booked');
        $this->actingAs($acad)->get('/reports/free-slots?day=FRI')->assertOk()
            ->assertDontSee('after working hours')->assertSee("Jumu&#039;ah break", false);
        // no "+ book" link in evening cells of the room timetable on a Thursday
        $html = $this->actingAs($acad)->get('/timetable?date=2026-10-08&building=TB')->assertOk()->getContent();
        $this->assertStringNotContainsString('start_time=17%3A30', $html);
        $this->assertStringNotContainsString('start_time=17:30', $html);
    }

    public function test_routine_viewer_shows_classes_running_into_the_next_evening_slot(): void
    {
        // ECSE Friday 5:30 – 7:10 PM classes run 10 minutes into Evening 2 (7:00 – 8:20)
        $ecse = Department::where('code', 'ECSE')->first();
        $c = ClassSchedule::where('department_id', $ecse->id)->where('day', 'FRI')->where('start_time', '17:30:00')->where('end_time', '19:10:00')->first();
        $this->assertNotNull($c);
        $html = $this->actingAs($this->user('acad@nub.ac.bd'))->get('/routine?department_id='.$ecse->id)->assertOk()->getContent();
        $this->assertStringContainsString('continued, until 7:10 PM', $html);
        $this->actingAs($this->user('acad@nub.ac.bd'))->get('/routine?view=master&day=FRI')->assertOk()->assertSee('continued, until 7:10 PM');
        $this->actingAs($this->user('acad@nub.ac.bd'))->get('/routine/export?department_id='.$ecse->id)->assertOk();
    }

    public function test_room_timetable_filters_by_date_and_department(): void
    {
        $bba = Department::where('code', 'BBA')->first();
        $u = $this->user('acad@nub.ac.bd');
        // Sunday 4 Oct 2026: BBA's MAT 2120-B is in B003 on Sundays only (B006 on Tuesdays)
        $res = $this->actingAs($u)->get('/timetable?date=2026-10-04&department_id='.$bba->id)->assertOk()
            ->assertSee('Sunday, 04 Oct 2026')->assertSee('Showing <b>BBA</b>', false)->assertSee('MAT 2120');
        $used = \App\Models\Room::whereIn('id', array_keys($res->viewData('cells')))->pluck('number')->all();
        $this->assertContains('B003', $used);
        $this->assertNotContains('B006', $used);
        $this->assertTrue($res->viewData('rooms')->every(fn ($r) => in_array($r->number, $used, true)
            || \App\Models\RoomAllocation::where('room_id', $r->id)->where('department_id', $bba->id)->exists()));
        // a date outside the semester shows no routine classes
        $this->assertSame([], $this->actingAs($u)->get('/timetable?date=2027-03-07')->assertOk()->assertSee('outside')->viewData('cells'));
    }

    public function test_teacher_load_report(): void
    {
        $vc = $this->user('vc@nub.ac.bd');
        // hidden by default: no menu item, no page
        $this->actingAs($vc)->get('/reports/faculty-load')->assertNotFound();
        $this->actingAs($vc)->get('/analytics')->assertOk()->assertDontSee('Teacher load');
        config(['features.teacher_load' => true]);
        $cseId = Department::where('code', 'CSE')->value('id');
        $c = ClassSchedule::where('department_id', $cseId)->whereNotNull('faculty')->where('faculty', '!=', '')->first();
        $fac = strtoupper(trim(preg_split('/\s*[\/,&+]\s*/', $c->faculty)[0]));

        $this->actingAs($vc)->get('/reports/faculty-load')->assertOk()->assertSee('Teacher-wise load')->assertSee('Overload');
        $res = $this->actingAs($vc)->get('/reports/faculty-load?department_id='.$cseId.'&q='.urlencode($fac).'&sort=classes&max=10&min=2');
        $res->assertOk()->assertSee($fac)->assertSee('/routine?', false);
        $this->actingAs($this->user('bangla@nub.ac.bd'))->get('/reports/faculty-load?band=Overload')->assertOk();

        $csv = $this->actingAs($vc)->get('/reports/faculty-load/export?department_id='.$cseId)->streamedContent();
        $this->assertStringContainsString('Contact hours/week', $csv);
        $this->assertStringContainsString($fac, $csv);
    }

    public function test_analytics_can_be_filtered_by_department_against_its_allocated_rooms(): void
    {
        $vc = $this->user('vc@nub.ac.bd');
        $sem = Semester::active();
        $cse = Department::where('code', 'CSE')->first();
        $svc = app(\App\Services\AnalyticsService::class);
        $all = $svc->build($sem);
        $one = $svc->build($sem, ['department_id' => $cse->id]);

        $allocated = \App\Models\RoomAllocation::where('semester_id', $sem->id)->where('department_id', $cse->id)
            ->whereHas('room', fn ($q) => $q->where('is_active', true))->distinct()->count('room_id');
        $this->assertGreaterThan(0, $allocated);
        $this->assertSame('allocated', $one['scope']['basis']);
        $this->assertSame($allocated, $one['scope']['rooms']);
        $this->assertSame($allocated, $one['summary']['rooms']);
        $this->assertSame(ClassSchedule::where('department_id', $cse->id)->count(), $one['summary']['classes']);
        // a cell = CSE classes in that slot ÷ CSE's allocated rooms
        $c = collect($one['heatmap']['cells'])->flatten(1)->sortByDesc('occupied')->first();
        $this->assertEquals(round($c['occupied'] / $allocated * 100, 1), $c['pct'], '', 0.11);
        // department rows keep their university-wide rank
        $this->assertCount(1, $one['departments']);
        $this->assertSame($all['departments']->firstWhere(fn ($r) => $r['department']->id === $cse->id)['rank'], $one['departments']->first()['rank']);
        $this->assertSame($all['departments']->whereNotNull('rank')->count(), $one['scope']['ranked']);

        $this->actingAs($vc)->get('/analytics?department_id='.$cse->id)->assertOk()
            ->assertSee('Computer Science')->assertSee('allocated rooms')->assertSee('Whole university');
        $this->actingAs($vc)->get('/analytics?department_id='.$cse->id.'&building=TB')->assertOk();
        $csv = $this->actingAs($vc)->get('/analytics/export/slots?department_id='.$cse->id)->streamedContent();
        $this->assertStringContainsString('%', $csv);
        // dashboard: department heads see their own department's heatmap; anyone can switch
        $this->actingAs($this->user('cse@nub.ac.bd'))->get('/dashboard')->assertOk()->assertSee('rooms busy?')->assertSee("allocated");
        $this->actingAs($this->user('acad@nub.ac.bd'))->get('/dashboard?department_id='.$cse->id)->assertOk()->assertSee('allocated');
        $this->actingAs($vc)->get('/dashboard?department_id='.$cse->id)->assertRedirect('/analytics?department_id='.$cse->id);
        $this->actingAs($vc)->get('/reports/department/'.$cse->id)->assertOk()->assertSee('rooms busy?');
    }

    public function test_departments_set_their_own_rooms_and_see_only_their_own_analytics(): void
    {
        $sem = Semester::active();
        $cse = Department::where('code', 'CSE')->first();
        $eee = Department::where('code', 'EEE')->first();
        $cseHead = $this->user('cse@nub.ac.bd');
        $acad = $this->user('acad@nub.ac.bd');
        $alloc = fn ($roomId, $shift = 'day') => \App\Models\RoomAllocation::where(['semester_id' => $sem->id, 'room_id' => $roomId, 'shift' => $shift])->value('department_id');

        $free = Room::where('is_active', true)->where('type', 'classroom')
            ->whereDoesntHave('allocations', fn ($q) => $q->where('semester_id', $sem->id)->where('shift', 'day')->whereNotNull('department_id'))->first();
        $eeeRoom = \App\Models\RoomAllocation::where('semester_id', $sem->id)->where('shift', 'day')->where('department_id', $eee->id)->value('room_id');
        $this->assertNotNull($free);
        $this->assertNotNull($eeeRoom);

        // a department head takes a free room; another department's room is refused; other departments cannot be changed
        $this->actingAs($cseHead)->get('/my-rooms')->assertOk()->assertSee('My department')->assertSee('Add rooms to CSE');
        $this->actingAs($cseHead)->post('/my-rooms', ['department_id' => $cse->id, 'shift' => 'day', 'room_ids' => [$free->id, $eeeRoom]])
            ->assertRedirect()->assertSessionHas('error');
        $this->assertSame($cse->id, $alloc($free->id));
        $this->assertSame($eee->id, $alloc($eeeRoom));
        $this->actingAs($cseHead)->post('/my-rooms', ['department_id' => $eee->id, 'shift' => 'day', 'room_ids' => [$free->id]])->assertForbidden();

        // everyone sees who owns the room
        $this->actingAs($this->user('vc@nub.ac.bd'))->get('/rooms/'.$free->id)->assertOk()->assertSee('owner-tag', false)->assertSee('Allocated to CSE');
        $this->actingAs($acad)->get('/timetable?day=SUN')->assertOk()->assertSee('Allocated to CSE');

        // releasing: only its own allocation
        $mine = \App\Models\RoomAllocation::where(['semester_id' => $sem->id, 'room_id' => $free->id, 'shift' => 'day'])->first();
        $theirs = \App\Models\RoomAllocation::where(['semester_id' => $sem->id, 'room_id' => $eeeRoom, 'shift' => 'day'])->first();
        $this->actingAs($cseHead)->delete('/my-rooms/'.$theirs->id)->assertForbidden();
        $this->actingAs($cseHead)->delete('/my-rooms/'.$mine->id)->assertRedirect();
        $this->assertNull($alloc($free->id));

        // ACAD can move a room between departments
        $this->actingAs($acad)->get('/my-rooms?department_id='.$cse->id)->assertOk()->assertSee('Assign rooms to departments');
        $this->actingAs($acad)->post('/my-rooms', ['department_id' => $cse->id, 'shift' => 'day', 'room_ids' => [$eeeRoom]])->assertSessionHas('success');
        $this->assertSame($cse->id, $alloc($eeeRoom));

        // a department head's analytics and dashboard are their own department only
        $this->actingAs($cseHead)->get('/analytics')->assertOk()->assertSee('Computer Science')->assertDontSee('Whole university')
            ->assertDontSee('All departments (whole university)');
        $this->actingAs($cseHead)->get('/analytics?department_id='.$eee->id)->assertOk()->assertSee('All figures on this page are for CSE');
        $csv = $this->actingAs($cseHead)->get('/analytics/export/departments?department_id='.$eee->id)->streamedContent();
        $this->assertStringContainsString(',CSE,', $csv);
        $this->assertStringNotContainsString(',EEE,', $csv);
        $this->actingAs($cseHead)->get('/dashboard?department_id='.$eee->id)->assertOk()->assertSee('CSE room use')->assertDontSee('All departments</option>', false);
        $this->actingAs($cseHead)->get('/reports/department/'.$eee->id)->assertForbidden();
        $this->actingAs($cseHead)->get('/reports/department/'.$cse->id)->assertOk();
        config(['features.teacher_load' => true]);
        $this->actingAs($cseHead)->get('/reports/faculty-load?department_id='.$eee->id)->assertOk()->assertDontSee('>EEE<', false);
        // ACAD still sees the whole university
        $this->actingAs($acad)->get('/analytics')->assertOk()->assertSee('All departments (whole university)');
    }

    public function test_seat_check_matches_registered_students_to_rooms_and_plans_moves(): void
    {
        $sem = Semester::where('is_active', true)->first();
        $this->assertSame(1016, \App\Models\SectionEnrollment::count());
        $this->assertSame(30460, (int) \App\Models\SectionEnrollment::sum('students'));

        // routine sections are matched to the registration letters
        $svc = app(\App\Services\SeatCheckService::class);
        $reg = [];
        foreach (\App\Models\SectionEnrollment::all() as $e) {
            $reg[$e->department_id][$e->course_code][$e->section] = $e->students;
        }
        $d = fn ($code) => Department::where('code', $code)->value('id');
        $m = fn ($dept, $course, $section) => $svc->match($reg, new ClassSchedule(['department_id' => $d($dept), 'course_code' => $course, 'section' => $section]));
        $this->assertSame([52, 'exact'], array_values(array_slice($m('EBTX', 'TE 2106', '4B (C,D)'), 0, 2)));  // lab groups C + D
        $this->assertSame([64, 'exact'], array_values(array_slice($m('CSE', 'BANG 1101', '6B'), 0, 2)));        // batch 6, section B
        $this->assertSame([41, 'exact'], array_values(array_slice($m('EBTX', 'ATEX 4101', '8AB'), 0, 2)));     // last letter
        $this->assertSame([38, 'whole'], array_values(array_slice($m('BTX', 'ATEX 4101', '10ATEX'), 0, 2)));   // the whole course
        $this->assertSame([32, 'single'], array_values(array_slice($m('CSE', 'CSE 4138', '11E'), 0, 2)));      // one section only
        $this->assertSame([null, 'nosection'], array_values(array_slice($m('EBTX', 'BUS 1113', '1D'), 0, 2)));
        $this->assertSame([null, 'nodept'], array_values(array_slice($m('BBA', 'BBA 1101', 'A'), 0, 2)));

        $data = $svc->build($sem);
        $this->assertGreaterThan(0, $data['counts']['over']);
        $this->assertSame($data['sittings'], array_sum($data['counts']));

        // BANG 1101 6B: 64 students in a 35-seat room on Monday
        $s = $data['rows']->first(fn ($s) => $s['day'] === 'MON' && $s['room']->label() === '702 (MB)' && $s['start'] === '14:30:00');
        $this->assertSame(['over', 64, 35, 29], [$s['status'], $s['students'], $s['seats'], $s['excess']]);

        // a planned room has enough seats, is the same kind, is free then and is given to one class only
        $given = [];
        foreach ($data['overloaded']->whereNotNull('plan') as $s) {
            $r = $s['plan']['room'];
            $this->assertGreaterThanOrEqual($s['students'], $r->capacity);
            $this->assertSame($s['room']->type, $r->type);
            $busy = ClassSchedule::where('semester_id', $sem->id)->where('room_id', $r->id)->where('day', $s['day'])
                ->where('start_time', '<', $s['end'])->where('end_time', '>', $s['start'])
                ->whereIn('week_pattern', $s['week'] === 'all' ? ['all', 'odd', 'even'] : ['all', $s['week']])->exists();
            // free, or left by a class the plan moves out first
            $this->assertTrue(! $busy || $s['plan']['after'] !== null, "{$r->label()} is busy on {$s['day']} {$s['start']}");
            $slot = $r->id.'|'.$s['day'].'|'.$s['start'].'|'.$s['week'];
            $this->assertArrayNotHasKey($slot, $given);
            $given[$slot] = true;
        }
        $this->assertNotEmpty($given);

        // the page: everyone sees it; a department admin only their own departments
        $this->actingAs($this->user('admin@nub.ac.bd'))->get('/seat-check')->assertOk()
            ->assertSee('Room fit analysis')->assertSee('Overloaded classes and where to move them')->assertSee('BANG 1101');
        $this->actingAs($this->user('vc@nub.ac.bd'))->get('/seat-check?status=over')->assertOk()->assertSee('702 (MB)');
        $this->actingAs($this->user('bba@nub.ac.bd'))->get('/seat-check?department_id='.$d('CSE'))->assertForbidden();
        $this->actingAs($this->user('bba@nub.ac.bd'))->get('/seat-check')->assertOk()->assertSee('No registered-student counts');
    }

    public function test_admins_add_and_bulk_upload_registered_students_and_the_check_follows(): void
    {
        $sem = Semester::where('is_active', true)->first();
        $bba = Department::where('code', 'BBA')->first();
        $class = ClassSchedule::with('room')->where('department_id', $bba->id)->whereNotNull('room_id')
            ->whereHas('room', fn ($q) => $q->whereNotNull('capacity'))->orderBy('id')->first();
        $letter = substr(preg_replace('/[^A-Z]/', '', strtoupper($class->section)) ?: 'A', -1);
        $status = function () use ($sem, $class) {
            $s = app(\App\Services\SeatCheckService::class)->build($sem)['rows']->first(fn ($s) => collect($s['classes'])->contains(fn ($m) => $m['class']->id === $class->id));
            return [$s['status'], $s['students']];
        };
        $this->assertSame(['nodata', null], $status());

        // one section by hand: too many students for the room
        $bbaAdmin = $this->user('bba@nub.ac.bd');
        $too = $class->room->capacity + 7;
        $this->actingAs($bbaAdmin)->post('/seat-check/students', [
            'department_id' => $bba->id, 'course_code' => strtolower(str_replace(' ', '', $class->course_code)), 'section' => strtolower($letter), 'students' => $too,
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(['over', $too], $status());
        $this->assertDatabaseHas('activity_logs', ['action' => 'created', 'subject_type' => 'SectionEnrollment']);

        // changing the number turns it green
        $e = \App\Models\SectionEnrollment::where('department_id', $bba->id)->firstOrFail();
        $this->assertSame($class->course_code, $e->course_code);
        $this->actingAs($bbaAdmin)->put('/seat-check/students/'.$e->id, [
            'department_id' => $bba->id, 'course_code' => $e->course_code, 'section' => $e->section, 'students' => 10,
        ])->assertRedirect();
        $this->assertSame(['ok', 10], $status());

        // a department admin cannot touch another department's list
        $cse = Department::where('code', 'CSE')->first();
        $this->actingAs($bbaAdmin)->post('/seat-check/students', ['department_id' => $cse->id, 'course_code' => 'CSE 1101', 'section' => 'A', 'students' => 5])->assertForbidden();
        $cseRow = \App\Models\SectionEnrollment::where('department_id', $cse->id)->first();
        $this->actingAs($bbaAdmin)->delete('/seat-check/students/'.$cseRow->id)->assertForbidden();
        $this->actingAs($this->user('vc@nub.ac.bd'))->post('/seat-check/students', ['department_id' => $bba->id, 'course_code' => 'BBA 1101', 'section' => 'A', 'students' => 5])->assertForbidden();

        // bulk upload with the registration sheet's own headers; bad rows are skipped and reported
        $csv = "Course Code,Section,Course Title,No. Of Student,Teacher\n"
            ."{$class->course_code},{$letter},Some course,".($class->room->capacity).",XYZ\n"
            ."BBA 9999,A,Extra,20,\n"
            ."not a code,A,Bad,20,\n"
            ."BBA 1102,B,Bad number,many,\n";
        $this->actingAs($bbaAdmin)->post('/seat-check/upload', [
            'semester_id' => $sem->id, 'department_id' => $bba->id, 'replace' => 1,
            'file' => UploadedFile::fake()->createWithContent('bba.csv', $csv),
        ])->assertRedirect()->assertSessionHas('import_errors', fn ($errs) => count($errs) === 2);
        $this->assertSame(2, \App\Models\SectionEnrollment::where('department_id', $bba->id)->count());
        $this->assertSame(['near', $class->room->capacity], $status());
        $this->assertDatabaseHas('activity_logs', ['action' => 'imported', 'description' => 'Uploaded registered students for BBA: 2 sections added, 0 updated, old list replaced (1 removed), 2 rows skipped']);

        // a file with a department column, for several departments, needs rights for each
        $csv2 = "department,course_code,section,students\nBBA,BBA 9999,A,25\nCSE,CSE 1101,A,1\n";
        $this->actingAs($bbaAdmin)->post('/seat-check/upload', ['semester_id' => $sem->id, 'file' => UploadedFile::fake()->createWithContent('two.csv', $csv2)])
            ->assertSessionHas('import_errors', fn ($errs) => count($errs) === 1);
        $this->assertSame(25, \App\Models\SectionEnrollment::where('department_id', $bba->id)->where('course_code', 'BBA 9999')->value('students'));
        $this->assertNotSame(1, $cseRow->fresh()->students);

        $this->actingAs($bbaAdmin)->get('/seat-check/students')->assertOk()->assertSee('BBA 9999')->assertDontSee('Microprocessor and Assembly Language Programming');
        $this->actingAs($bbaAdmin)->get('/seat-check/template')->assertOk()->assertDownload('registered-students-template.xlsx');
    }

    public function test_seat_check_ranks_departments_filters_and_suggests_courses(): void
    {
        $sem = Semester::where('is_active', true)->first();
        $svc = app(\App\Services\SeatCheckService::class);
        $code = fn ($c) => Department::where('code', $c)->value('id');

        // ranking: only departments with a list; 1..n by seat-fit score
        $r = $svc->report($sem);
        $ranked = $r['departments']->filter(fn ($x) => $x['rank'] !== null);
        $this->assertSame(['BTX', 'CSE', 'EBTX', 'ECSE'], $ranked->map(fn ($x) => $x['department']->code)->values()->all()); // alphabetical rows
        $this->assertSame([1, 2, 3, 4], $ranked->pluck('rank')->sort()->values()->all());
        $this->assertSame('BTX', $r['best']['department']->code);
        $this->assertSame('EBTX', $r['worst']['department']->code);
        $this->assertSame($ranked->sortBy('rank')->pluck('score')->all(), $ranked->sortBy('rank')->pluck('score')->sortDesc()->values()->all());
        $this->assertNull($r['departments']->firstWhere('department.code', 'BBA')['rank'] ?? null);
        $this->assertSame(['A', 'Excellent', 'success'], \App\Services\SeatCheckService::grade(95));
        $this->assertSame('D', \App\Services\SeatCheckService::grade(10)[0]);
        $this->assertSame($r['checked'], $r['dist']['ALL'] ? array_sum($r['dist']['ALL']) : 0);

        // filters narrow the classes
        $fri = $svc->build($sem, ['day' => 'FRI', 'shift' => 'evening']);
        $this->assertTrue($fri['rows']->every(fn ($s) => $s['day'] === 'FRI'));
        $slot = \App\Models\TimeSlot::where('label', 'Slot 2')->first();
        $this->assertTrue($svc->build($sem, ['slot' => $slot->id])['rows']->every(fn ($s) => $s['s'] < $slot->endMinutes() && $s['e'] > $slot->startMinutes()));
        $q = $svc->build($sem, ['q' => 'bang 1101', 'department_id' => $code('CSE')]);
        $this->assertSame(4, $q['rows']->count());
        $room = Room::where('number', '702')->where('building', 'MB')->first();
        $this->assertTrue($svc->build($sem, ['room_id' => $room->id])['rows']->every(fn ($s) => $s['room']->id === $room->id));
        $under = $svc->build($sem, ['status' => 'under'])['rows'];
        $this->assertNotEmpty($under);
        $this->assertTrue($under->every(fn ($s) => $s['status'] === 'ok' && $s['fill'] < 50));

        $this->actingAs($this->user('admin@nub.ac.bd'))->get('/seat-check/report')->assertOk()
            ->assertSee('Department scorecard')->assertSee('When rooms are overloaded')->assertSee('Courses that do not fit')->assertSee('Big rooms with small classes');
        $this->actingAs($this->user('cse@nub.ac.bd'))->get('/seat-check/report?department_id='.$code('BTX'))->assertForbidden();

        // suggestions for the add form: routine + list, own departments only
        $json = $this->actingAs($this->user('cse@nub.ac.bd'))->getJson('/seat-check/suggest?department_id='.$code('CSE'))->assertOk()->json();
        $c = collect($json)->firstWhere('code', 'CSE 3124');
        $this->assertSame(['A', 'B', 'C'], $c['sections']);
        $this->assertSame(['7A', '7B', '7C'], $c['routine']);
        $this->assertSame(53, $c['listed']['B']);
        $this->assertSame('Microprocessor and Assembly Language Programming', $c['title']);
        $this->actingAs($this->user('cse@nub.ac.bd'))->getJson('/seat-check/suggest?department_id='.$code('BTX'))->assertForbidden();
    }

    public function test_teaching_hours_report_counts_theory_and_lab_hours_per_department(): void
    {
        $sem = Semester::where('is_active', true)->first();
        $svc = app(\App\Services\TeachingHoursService::class);
        $cse = Department::where('code', 'CSE')->first();
        $d = $svc->build($sem, [], 14);
        $t = $d['total'];

        // every class: its length in hours; a lab every other week counts half
        $expected = ClassSchedule::where('semester_id', $sem->id)->get()
            ->sum(fn ($c) => $c->durationMinutes() / 60 * ($c->week_pattern === 'all' ? 1 : 0.5));
        $this->assertEqualsWithDelta($expected, $t['hours'], 0.01);
        $this->assertEqualsWithDelta($t['hours'], $t['theory'] + $t['lab'], 0.01);
        $this->assertEqualsWithDelta($t['hours'] * 14, $t['semester'], 0.01);
        $this->assertEqualsWithDelta($t['hours'], $d['departments']->sum('hours'), 0.01);
        $this->assertLessThanOrEqual($t['hours'], $t['room_hours']);
        $this->assertEqualsWithDelta($t['hours'], array_sum($d['byDay']['ALL']), 0.01);

        $row = $d['departments']->firstWhere('department.code', 'CSE');
        $labs = ClassSchedule::where('department_id', $cse->id)->where('class_type', 'lab')->get()
            ->sum(fn ($c) => $c->durationMinutes() / 60 * ($c->week_pattern === 'all' ? 1 : 0.5));
        $this->assertEqualsWithDelta($labs, $row['lab'], 0.01);
        $this->assertSame(1, $row['rank']); // CSE teaches the most hours
        $this->assertSame($d['departments']->pluck('department.code')->sort()->values()->all(), $d['departments']->pluck('department.code')->all());

        // courses add up to the department; filters narrow
        $only = $svc->build($sem, ['department_id' => $cse->id, 'class_type' => 'lab'], 14);
        $this->assertEqualsWithDelta($labs, $only['total']['hours'], 0.01);
        $this->assertEqualsWithDelta($labs, $only['courses']->sum('hours'), 0.01);
        $this->assertSame(0.0, (float) $only['total']['theory']);
        $this->assertSame('2h 30m', \App\Services\TeachingHoursService::hm(2.5));
        $this->assertSame('50m', \App\Services\TeachingHoursService::hm(50 / 60));

        // per class: length and routine times; per section per week
        $c = $d['courses']->first(fn ($x) => $x['code'] === 'CSE 3124' && $x['department']->code === 'CSE');
        $this->assertSame(80, $c['kinds']['theory']['length']);
        $this->assertEqualsWithDelta(2.0, $c['kinds']['theory']['per_section'], 0.01);
        $this->assertEqualsWithDelta(80 / 60 * 2, $c['kinds']['theory']['hours_per_section'], 0.01);
        $this->assertContains('9:30 AM – 10:50 AM', $c['kinds']['theory']['times']);
        $this->assertSame([80, 80], [$row['theory_len'], $row['lab_len']]);

        $this->actingAs($this->user('vc@nub.ac.bd'))->get('/teaching-hours')->assertOk()
            ->assertSee('Department-wise teaching hours')->assertSee('Per class: how long one theory class and one lab is')->assertSee('Course-wise hours')->assertSee('Hours by time of day');
        $this->actingAs($this->user('bba@nub.ac.bd'))->get('/teaching-hours')->assertOk()->assertDontSee('Computer Science');
        $this->actingAs($this->user('bba@nub.ac.bd'))->get('/teaching-hours?department_id='.$cse->id)->assertForbidden();
        $this->actingAs($this->user('admin@nub.ac.bd'))->get('/teaching-hours/export')->assertOk()->assertDownload('teaching-hours-fall-2026.xlsx');
    }

    public function test_free_room_search_lists_rooms_free_for_part_of_a_long_time(): void
    {
        // gaps of 30 minutes or more between busy stretches
        $g = \App\Services\AvailabilityService::gaps(480, 1130, [[480, 560], [660, 740], [700, 760], [1000, 1110]]);
        $this->assertSame([[560, 660], [760, 1000]], $g);
        $this->assertSame([[480, 1130]], \App\Services\AvailabilityService::gaps(480, 1130, []));

        $sem = Semester::where('is_active', true)->first();
        $r = app(\App\Services\AvailabilityService::class)->search($sem, 'FRI', 480, 1130, Carbon::parse('2026-12-25'), ['type' => 'classroom']);
        $this->assertSame(['107 (TB)', '314 (TB)'], $r['free']->map->label()->sort()->values()->all()); // empty all day
        $partly = $r['busy']->filter(fn ($room) => $room->freeMinutes > 0);
        $this->assertGreaterThan(50, $partly->count());
        foreach ($partly as $room) {
            foreach ($room->freeGaps as [$gs, $ge]) {
                $this->assertFalse($room->occupiedBy->contains(fn ($c) => $c->startMinutes() < $ge && $c->endMinutes() > $gs));
            }
        }

        $this->actingAs($this->user('acad@nub.ac.bd'))->get('/find-room?mode=date&date=2026-12-25&start_time=08:00&end_time=18:50')->assertOk()
            ->assertSee('Classrooms free part of the time')->assertSee('free part of the time')
            ->assertSee('Free in each slot')->assertSee('2 classrooms, 15 labs', false);
        // the slot report: 414 (MB) has a class until 9:40, so in Slot 2 it is free from 9:40
        $this->actingAs($this->user('acad@nub.ac.bd'))->get('/reports/free-slots?date=2026-12-25')->assertOk()->assertSeeText('414 · 9:40 AM – 10:50 AM');
        $this->actingAs($this->user('acad@nub.ac.bd'))->get('/analytics')->assertOk()->assertSee('after 6:50 PM: only the room-slots where a class is held');
    }

    public function test_routine_viewer_colours_slots_by_traffic(): void
    {
        $t = \App\Support\Heat::slotTraffic([1 => 7, 2 => 51, 3 => 83, 4 => 71, 5 => 0]);
        $this->assertSame(['low', 'medium', 'high', 'high', 'none'], array_column($t, 'level'));

        $this->actingAs($this->user('acad@nub.ac.bd'))->get('/routine?view=master&day=SUN')->assertOk()
            ->assertSee('Slot traffic:')->assertSee('traffic-high', false)->assertSee('traffic-medium', false)->assertSee('83 classes');
    }

    public function test_capacity_figures_add_up_with_half_slot_labs(): void
    {
        // Friday has one odd/even-week lab: used 706.5, shown as 707, so idle is 214 (not 215)
        $sem = Semester::where('is_active', true)->first();
        $e = app(\App\Services\AnalyticsService::class)->build($sem, [])['summary']['shifts']['evening'];
        $this->assertSame([921, 707, 214], [$e['total'], $e['used'], $e['idle']]);
        $p = \App\Services\AnalyticsService::finishParts(['x' => ['total' => 10, 'used' => 2.5, 'extra' => 0, 'days' => ['FRI' => true], 'rooms' => 1]]);
        $this->assertSame($p['x']['total'], $p['x']['used'] + $p['x']['idle']);
    }
}
