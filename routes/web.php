<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\RoomController;
use App\Http\Controllers\Admin\SemesterController;
use App\Http\Controllers\Admin\TimeSlotController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CancellationController;
use App\Http\Controllers\MyRoomsController;
use App\Http\Controllers\NowController;
use App\Http\Controllers\RoutineController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\FacultyLoadController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\SeatCheckController;
use App\Http\Controllers\TimetableController;
use Illuminate\Support\Facades\Route;

// ---------------------------------------------------------------- sign-in (the only page open to guests)
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
});
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// ---------------------------------------------------------------- signed-in users
Route::middleware(['auth', 'role'])->group(function () {
    Route::get('/', fn () => redirect()->route('dashboard'))->name('home');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/semester/switch', [HomeController::class, 'switchSemester'])->name('semester.switch');

    // room finder, timetable and reports
    Route::get('/find-room', [HomeController::class, 'index'])->name('find-room');
    Route::get('/timetable', [TimetableController::class, 'index'])->name('timetable');
    Route::get('/routine', [RoutineController::class, 'index'])->name('routine');
    Route::get('/routine/export', [RoutineController::class, 'export'])->name('routine.export');
    Route::get('/now', [NowController::class, 'index'])->name('now');
    Route::get('/rooms/{room}', [TimetableController::class, 'room'])->name('rooms.show');
    Route::get('/reports/free-slots', [ReportController::class, 'freeSlots'])->name('reports.free');
    Route::get('/reports/department/{department}', [ReportController::class, 'department'])->name('reports.department');
    Route::get('/allocation', [ReportController::class, 'allocation'])->name('reports.allocation');
    Route::get('/reports/faculty-load', [FacultyLoadController::class, 'index'])->name('reports.faculty-load');
    Route::get('/reports/faculty-load/export', [FacultyLoadController::class, 'export'])->name('reports.faculty-load.export');
    Route::get('/exams', [ExamController::class, 'index'])->name('exams.index');
    Route::get('/exams/export', [ExamController::class, 'export'])->name('exams.export');

    Route::get('/teaching-hours', [\App\Http\Controllers\TeachingHoursController::class, 'index'])->name('reports.hours');
    Route::get('/teaching-hours/export', [\App\Http\Controllers\TeachingHoursController::class, 'export'])->name('reports.hours.export');
    Route::get('/seat-check', [SeatCheckController::class, 'index'])->name('seats.index');
    Route::get('/seat-check/report', [SeatCheckController::class, 'report'])->name('seats.report');

    Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics');
    Route::get('/analytics/export/{type}', [AnalyticsController::class, 'export'])
        ->whereIn('type', ['rooms', 'departments', 'slots'])->name('analytics.export');

    // class schedules (manual entry) and bulk import
    Route::middleware('role:super_admin,acad,dept_admin')->group(function () {
        Route::get('schedules/create-one', [ScheduleController::class, 'createSingle'])->name('schedules.create-one');
        Route::post('schedules/check', [ScheduleController::class, 'check'])->name('schedules.check');
        Route::get('schedules/room-options', [ScheduleController::class, 'roomOptions'])->name('schedules.room-options');
        Route::resource('schedules', ScheduleController::class)->except('show');
        Route::post('schedules/bulk-delete', [ScheduleController::class, 'bulkDelete'])->name('schedules.bulk-delete');

        Route::get('imports', [ImportController::class, 'index'])->name('imports.index');
        Route::get('imports/create', [ImportController::class, 'create'])->name('imports.create');
        Route::post('imports', [ImportController::class, 'store'])->name('imports.store');
        Route::get('imports/template', [ImportController::class, 'template'])->name('imports.template');
        Route::get('imports/{import}', [ImportController::class, 'show'])->name('imports.show');
        Route::delete('imports/{import}', [ImportController::class, 'destroy'])->name('imports.destroy');

        Route::get('seat-check/students', [SeatCheckController::class, 'enrollments'])->name('seats.enrollments');
        Route::get('seat-check/suggest', [SeatCheckController::class, 'suggest'])->name('seats.suggest');
        Route::post('seat-check/students', [SeatCheckController::class, 'store'])->name('seats.enrollments.store');
        Route::put('seat-check/students/{enrollment}', [SeatCheckController::class, 'update'])->name('seats.enrollments.update');
        Route::delete('seat-check/students/{enrollment}', [SeatCheckController::class, 'destroy'])->name('seats.enrollments.destroy');
        Route::get('seat-check/upload', [SeatCheckController::class, 'importForm'])->name('seats.import');
        Route::post('seat-check/upload', [SeatCheckController::class, 'import'])->name('seats.import.store');
        Route::get('seat-check/template', [SeatCheckController::class, 'template'])->name('seats.template');

        Route::get('my-rooms', [MyRoomsController::class, 'index'])->name('my-rooms');
        Route::post('my-rooms', [MyRoomsController::class, 'store'])->name('my-rooms.store');
        Route::delete('my-rooms/{allocation}', [MyRoomsController::class, 'destroy'])->name('my-rooms.destroy');

        Route::get('exams/create', [ExamController::class, 'create'])->name('exams.create');
        Route::post('exams', [ExamController::class, 'store'])->name('exams.store');
        Route::delete('exams/{exam}', [ExamController::class, 'destroy'])->name('exams.destroy');

        Route::get('cancellations', [CancellationController::class, 'index'])->name('cancellations.index');
        Route::get('cancellations/create', [CancellationController::class, 'create'])->name('cancellations.create');
        Route::post('cancellations', [CancellationController::class, 'store'])->name('cancellations.store');
        Route::delete('cancellations/{cancellation}', [CancellationController::class, 'destroy'])->name('cancellations.destroy');

        Route::get('bookings', [BookingController::class, 'index'])->name('bookings.index');
        Route::get('bookings/create', [BookingController::class, 'create'])->name('bookings.create');
        Route::post('bookings', [BookingController::class, 'store'])->name('bookings.store');
        Route::get('bookings/approvals', [BookingController::class, 'approvals'])->name('bookings.approvals');
        Route::get('bookings/{booking}', [BookingController::class, 'show'])->name('bookings.show');
        Route::post('bookings/{booking}/approve', [BookingController::class, 'approve'])->name('bookings.approve');
        Route::post('bookings/{booking}/reject', [BookingController::class, 'reject'])->name('bookings.reject');
        Route::post('bookings/{booking}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');
    });

    // administration
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::middleware('role:super_admin,acad')->group(function () {
            Route::resource('semesters', SemesterController::class)->except('show');
            Route::post('semesters/{semester}/activate', [SemesterController::class, 'activate'])->name('semesters.activate');
            Route::resource('rooms', RoomController::class)->except('show');
            Route::get('allocations', [RoomController::class, 'allocations'])->name('allocations');
            Route::post('allocations', [RoomController::class, 'saveAllocations'])->name('allocations.save');
        });
        Route::middleware('role:super_admin')->group(function () {
            Route::resource('departments', DepartmentController::class)->except('show');
            Route::resource('users', UserController::class)->except('show');
            Route::get('time-slots', [TimeSlotController::class, 'index'])->name('time-slots.index');
            Route::post('time-slots', [TimeSlotController::class, 'save'])->name('time-slots.save');
            Route::get('activity', [ActivityLogController::class, 'index'])->name('activity');
            Route::get('activity/export', [ActivityLogController::class, 'export'])->name('activity.export');
            Route::get('settings', [\App\Http\Controllers\Admin\SettingController::class, 'index'])->name('settings');
            Route::post('settings', [\App\Http\Controllers\Admin\SettingController::class, 'save'])->name('settings.save');
        });
    });
});
