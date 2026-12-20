<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('shift', 10)->default('day'); // day | evening
            $table->string('color', 9)->default('#64748b');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('department_user', function (Blueprint $table) {
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['department_id', 'user_id']);
        });

        Schema::create('semesters', function (Blueprint $table) {
            $table->id();
            $table->string('term', 10); // Spring | Summer | Fall
            $table->unsignedSmallInteger('year');
            $table->string('name');
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('is_active')->default(false)->index();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['term', 'year']);
        });

        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20);              // 401, B003, SB007A
            $table->string('building', 10);            // TB | MB | BASEMENT
            $table->string('code', 40)->unique();      // 401-MB, B003-MB, 108-TB
            $table->unsignedSmallInteger('floor')->nullable();
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->string('type', 12)->default('classroom'); // classroom | lab
            $table->string('lab_name')->nullable();
            $table->foreignId('owner_department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['building', 'number']);
        });

        // Which department a room is given to, per semester and per shift (Day / Evening)
        Schema::create('room_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('semester_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->string('shift', 10); // day | evening
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable(); // Reserve, Need to Set ...
            $table->timestamps();
            $table->unique(['semester_id', 'room_id', 'shift']);
        });

        // Standard slots used by the timetable grid and the analytics
        Schema::create('time_slots', function (Blueprint $table) {
            $table->id();
            $table->string('label', 40);
            $table->time('start_time');
            $table->time('end_time');
            $table->string('shift', 10)->default('day');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('semester_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('format', 20);
            $table->string('filename');
            $table->string('day_override', 3)->nullable();
            $table->unsignedInteger('rows_imported')->default(0);
            $table->unsignedInteger('rows_skipped')->default(0);
            $table->json('warnings')->nullable();
            $table->timestamps();
        });

        Schema::create('class_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('semester_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->string('day', 3); // SAT SUN MON TUE WED THU FRI
            $table->time('start_time');
            $table->time('end_time');
            $table->string('course_code', 30);
            $table->string('section', 20)->nullable();
            $table->string('faculty', 60)->nullable();
            $table->string('class_type', 10)->default('theory'); // theory | lab
            $table->string('week_pattern', 5)->default('all');   // all | odd | even
            $table->foreignId('import_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['semester_id', 'day', 'room_id']);
            $table->index(['semester_id', 'department_id']);
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('semester_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('initiated_by', 12); // department | acad
            $table->date('date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('purpose', 20); // makeup_class, extra_class, exam, seminar, workshop, meeting, event, other
            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('expected_attendees')->nullable();
            // pending_acad | pending_department | approved | rejected | cancelled
            $table->string('status', 20)->index();
            $table->foreignId('acad_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acad_approved_at')->nullable();
            $table->foreignId('dept_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dept_approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
            $table->index(['room_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('class_schedules');
        Schema::dropIfExists('import_batches');
        Schema::dropIfExists('time_slots');
        Schema::dropIfExists('room_allocations');
        Schema::dropIfExists('rooms');
        Schema::dropIfExists('semesters');
        Schema::dropIfExists('department_user');
        Schema::dropIfExists('departments');
    }
};
