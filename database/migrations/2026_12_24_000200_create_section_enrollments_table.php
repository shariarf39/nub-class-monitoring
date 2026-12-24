<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Registered students per course section (from the "Course-wise Number of Registered Students" lists). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('section_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('semester_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->string('course_code', 30);
            $table->string('section', 10);
            $table->string('course_title')->nullable();
            $table->unsignedSmallInteger('students');
            $table->string('teacher', 30)->nullable();
            $table->timestamps();
            $table->unique(['semester_id', 'department_id', 'course_code', 'section'], 'enrollment_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('section_enrollments');
    }
};
