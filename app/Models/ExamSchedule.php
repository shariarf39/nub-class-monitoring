<?php

namespace App\Models;

use App\Support\Time;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamSchedule extends Model
{
    use \App\Models\Concerns\LogsActivity;

    public const TYPES = [
        'mid' => 'Mid-term',
        'final' => 'Final',
        'quiz' => 'Class test / Quiz',
        'lab' => 'Lab exam',
        'makeup' => 'Make-up / Improvement',
    ];

    protected $fillable = [
        'semester_id', 'department_id', 'room_id', 'exam_type', 'course_code', 'course_title', 'section',
        'date', 'start_time', 'end_time', 'students', 'invigilators', 'note', 'created_by',
    ];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function startMinutes(): int
    {
        return Time::toMinutes($this->start_time);
    }

    public function endMinutes(): int
    {
        return Time::toMinutes($this->end_time);
    }

    public function timeRange(): string
    {
        return Time::range($this->start_time, $this->end_time);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->exam_type] ?? $this->exam_type;
    }

    /** @return string[] */
    public function invigilatorList(): array
    {
        return array_values(array_filter(array_map(fn ($s) => strtoupper(trim($s)), preg_split('/[,;\/]+/', (string) $this->invigilators))));
    }

    public function activityLabel(): string
    {
        return trim($this->course_code.' '.$this->section).' · '.($this->room?->label() ?? '?')
            .' · '.\Illuminate\Support\Carbon::parse($this->date)->format('d M Y').' '.$this->timeRange();
    }
}
