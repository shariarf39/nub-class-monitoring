<?php

namespace App\Models;

use App\Support\Days;
use App\Support\Time;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassSchedule extends Model
{
    use \App\Models\Concerns\LogsActivity;

    protected $fillable = [
        'semester_id', 'department_id', 'room_id', 'day', 'start_time', 'end_time',
        'course_code', 'section', 'faculty', 'class_type', 'week_pattern',
        'import_batch_id', 'created_by',
    ];

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function cancellations(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ClassCancellation::class);
    }

    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class);
    }

    public function startMinutes(): int
    {
        return Time::toMinutes($this->start_time);
    }

    public function endMinutes(): int
    {
        return Time::toMinutes($this->end_time);
    }

    public function durationMinutes(): int
    {
        return max(0, $this->endMinutes() - $this->startMinutes());
    }

    public function timeRange(): string
    {
        return Time::range($this->start_time, $this->end_time);
    }

    public function dayName(): string
    {
        return Days::name($this->day);
    }

    public function title(): string
    {
        return trim($this->course_code.($this->section ? ' ['.$this->section.']' : ''));
    }

    /** Runs on the given week parity? ("odd"/"even"/null = any week) */
    public function runsInWeek(?string $parity): bool
    {
        return $parity === null || $this->week_pattern === 'all' || $this->week_pattern === $parity;
    }

    public function activityLabel(): string
    {
        return trim($this->course_code.' '.$this->section).' ('.($this->department?->code ?? '?').') · '.($this->room?->label() ?? '?')
            .' · '.\App\Support\Days::name($this->day).' '.$this->timeRange();
    }
}
