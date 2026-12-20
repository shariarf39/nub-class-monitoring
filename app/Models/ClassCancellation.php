<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassCancellation extends Model
{
    public const REASONS = [
        'faculty_leave' => 'Faculty on leave',
        'holiday' => 'Holiday / university closed',
        'exam' => 'Exam period',
        'event' => 'University event',
        'rescheduled' => 'Rescheduled (make-up later)',
        'other' => 'Other',
    ];

    protected $fillable = [
        'semester_id', 'class_schedule_id', 'department_id', 'room_id', 'date', 'reason', 'note', 'cancelled_by',
    ];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function classSchedule(): BelongsTo
    {
        return $this->belongsTo(ClassSchedule::class);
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

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? $this->reason;
    }
}
