<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'user_name', 'user_role', 'action', 'subject_type', 'subject_id', 'description', 'changes', 'ip', 'user_agent'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }

    /** action => [label, badge colour] */
    public const ACTIONS = [
        'login' => ['Signed in', 'success'],
        'logout' => ['Signed out', 'secondary'],
        'login_failed' => ['Failed sign-in', 'danger'],
        'created' => ['Created', 'primary'],
        'updated' => ['Changed', 'warning'],
        'deleted' => ['Deleted', 'danger'],
        'imported' => ['Imported', 'info'],
        'approved' => ['Approved', 'success'],
        'rejected' => ['Rejected', 'danger'],
        'cancelled' => ['Cancelled', 'dark'],
        'activated' => ['Activated', 'info'],
    ];

    /** short model name => label */
    public const SUBJECTS = [
        'ClassSchedule' => 'Class', 'Booking' => 'Booking', 'ClassCancellation' => 'Class cancellation',
        'ExamSchedule' => 'Exam', 'Room' => 'Room', 'RoomAllocation' => 'Room allocation',
        'Department' => 'Department', 'User' => 'User', 'Semester' => 'Semester', 'TimeSlot' => 'Time slot',
        'ImportBatch' => 'Routine upload', 'Setting' => 'Setting', 'SectionEnrollment' => 'Registered students',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action][0] ?? ucfirst($this->action);
    }

    public function actionColor(): string
    {
        return self::ACTIONS[$this->action][1] ?? 'secondary';
    }

    public function subjectLabel(): ?string
    {
        return $this->subject_type ? (self::SUBJECTS[$this->subject_type] ?? $this->subject_type) : null;
    }
}
