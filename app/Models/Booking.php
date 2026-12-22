<?php

namespace App\Models;

use App\Support\Time;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Booking extends Model
{
    use \App\Models\Concerns\LogsActivity;

    public const PURPOSES = [
        'makeup_class' => 'Make-up class',
        'extra_class' => 'Extra class',
        'exam' => 'Exam / Quiz',
        'seminar' => 'Seminar',
        'workshop' => 'Workshop / Training',
        'meeting' => 'Meeting',
        'event' => 'Event / Program',
        'other' => 'Other',
    ];

    public const STATUSES = [
        'pending_acad' => 'Waiting for ACAD approval',
        'pending_department' => 'Waiting for Department approval',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'cancelled' => 'Cancelled',
    ];

    public const STATUS_COLORS = [
        'pending_acad' => 'warning',
        'pending_department' => 'info',
        'approved' => 'success',
        'rejected' => 'danger',
        'cancelled' => 'secondary',
    ];

    protected $fillable = [
        'semester_id', 'room_id', 'department_id', 'requested_by', 'initiated_by', 'date',
        'start_time', 'end_time', 'purpose', 'title', 'description', 'expected_attendees', 'status',
        'acad_approved_by', 'acad_approved_at', 'dept_approved_by', 'dept_approved_at',
        'rejected_by', 'rejection_reason',
    ];

    protected $casts = [
        'date' => 'date',
        'acad_approved_at' => 'datetime',
        'dept_approved_at' => 'datetime',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function acadApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acad_approved_by');
    }

    public function deptApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dept_approved_by');
    }

    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function isPending(): bool
    {
        return in_array($this->status, ['pending_acad', 'pending_department'], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusColor(): string
    {
        return self::STATUS_COLORS[$this->status] ?? 'secondary';
    }

    public function purposeLabel(): string
    {
        return self::PURPOSES[$this->purpose] ?? $this->purpose;
    }

    public function timeRange(): string
    {
        return Time::range($this->start_time, $this->end_time);
    }

    public function startMinutes(): int
    {
        return Time::toMinutes($this->start_time);
    }

    public function endMinutes(): int
    {
        return Time::toMinutes($this->end_time);
    }

    public function scopeOverlapping($q, int $roomId, string $date, string $start, string $end)
    {
        return $q->where('room_id', $roomId)
            ->whereDate('date', $date)
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start);
    }

    public function activityLabel(): string
    {
        return '#'.$this->id.' '.($this->room?->label() ?? '?').' on '.\Illuminate\Support\Carbon::parse($this->date)->format('d M Y').' '.$this->timeRange()
            .($this->title ? ' ('.$this->title.')' : '');
    }

    /** A status change reads as approved / rejected / cancelled in the activity log. */
    public function activityAction(array $changes): ?string
    {
        $new = $changes['status'][1] ?? null;
        return in_array($new, ['approved', 'rejected', 'cancelled'], true) ? $new : null;
    }
}
