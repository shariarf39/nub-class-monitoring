<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Number of students registered in one section of a course. */
class SectionEnrollment extends Model
{
    use \App\Models\Concerns\LogsActivity;

    protected $fillable = ['semester_id', 'department_id', 'course_code', 'section', 'course_title', 'students', 'teacher'];

    protected $casts = ['students' => 'integer'];

    protected static function booted(): void
    {
        static::saving(function (SectionEnrollment $e) {
            $e->course_code = self::normaliseCode($e->course_code);
            $e->section = strtoupper(trim($e->section));
            $e->teacher = $e->teacher !== null ? (trim($e->teacher) ?: null) : null;
            $e->course_title = $e->course_title !== null ? (trim($e->course_title) ?: null) : null;
        });
    }

    /** "cse1101" / "CSE  1101" -> "CSE 1101" */
    public static function normaliseCode(?string $code): string
    {
        $code = strtoupper(preg_replace('/\s+/', ' ', trim((string) $code)));
        return preg_replace('/^([A-Z]+)\s*(\d)/', '$1 $2', $code);
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function activityLabel(): string
    {
        return "{$this->course_code} section {$this->section} ({$this->department?->code}): {$this->students} students";
    }
}
