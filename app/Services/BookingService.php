<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Semester;
use App\Models\User;
use App\Support\Time;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Booking workflow
 *  - Department admin requests a free room  → pending_acad        → ACAD approves      → approved
 *  - ACAD books a room for a department     → pending_department  → Department approves → approved
 *  - First come, first served: an overlapping request can only be approved when no earlier
 *    overlapping request is still pending. Approving one automatically rejects the later ones.
 */
class BookingService
{
    public function __construct(private AvailabilityService $availability) {}

    public function create(User $user, array $data): Booking
    {
        $date = Carbon::parse($data['date'])->startOfDay();
        $start = Time::normalize($data['start_time']);
        $end = Time::normalize($data['end_time']);

        if (! $start || ! $end || Time::toMinutes($end) <= Time::toMinutes($start)) {
            throw ValidationException::withMessages(['end_time' => 'End time must be after start time.']);
        }
        if ($date->lt(today())) {
            throw ValidationException::withMessages(['date' => 'You cannot book a room for a past date.']);
        }
        if (! \App\Support\Hours::bookableOn($date, $end)) {
            throw ValidationException::withMessages(['end_time' => \App\Support\Hours::message()]);
        }
        if (! $user->canManageDepartment((int) $data['department_id'])) {
            throw ValidationException::withMessages(['department_id' => 'You can only book for your own department.']);
        }

        $semester = Semester::where('start_date', '<=', $date->toDateString())
            ->where('end_date', '>=', $date->toDateString())
            ->orderByDesc('is_active')->first();
        if (! $semester) {
            throw ValidationException::withMessages(['date' => 'The date is outside every semester. Create the semester first.']);
        }

        $conflicts = $this->availability->conflictsFor((int) $data['room_id'], $date, $start, $end);
        $this->assertNoHardConflict($conflicts);

        $byAcad = $user->hasGlobalAccess();

        return Booking::create([
            'semester_id' => $semester->id,
            'room_id' => $data['room_id'],
            'department_id' => $data['department_id'],
            'requested_by' => $user->id,
            'initiated_by' => $byAcad ? 'acad' : 'department',
            'date' => $date->toDateString(),
            'start_time' => $start,
            'end_time' => $end,
            'purpose' => $data['purpose'],
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'expected_attendees' => $data['expected_attendees'] ?? null,
            'status' => $byAcad ? 'pending_department' : 'pending_acad',
            'acad_approved_by' => $byAcad ? $user->id : null,
            'acad_approved_at' => $byAcad ? now() : null,
        ]);
    }

    public function canDecide(User $user, Booking $booking): bool
    {
        if ($booking->status === 'pending_acad') {
            return $user->hasGlobalAccess();
        }
        if ($booking->status === 'pending_department') {
            return $user->isSuperAdmin()
                || ($user->isDeptAdmin() && $user->canManageDepartment($booking->department_id));
        }
        return false;
    }

    public function canCancel(User $user, Booking $booking): bool
    {
        if (! in_array($booking->status, ['pending_acad', 'pending_department', 'approved'], true)) {
            return false;
        }
        if ($booking->date->lt(today())) {
            return false;
        }
        return $user->hasGlobalAccess() || $booking->requested_by === $user->id
            || $user->canManageDepartment($booking->department_id);
    }

    /** Earlier overlapping requests that are still waiting (FCFS queue). */
    public function earlierPending(Booking $booking)
    {
        return Booking::overlapping($booking->room_id, $booking->date->toDateString(), $booking->start_time, $booking->end_time)
            ->where('id', '!=', $booking->id)
            ->whereIn('status', ['pending_acad', 'pending_department'])
            ->where(fn ($q) => $q->where('created_at', '<', $booking->created_at)
                ->orWhere(fn ($q) => $q->where('created_at', $booking->created_at)->where('id', '<', $booking->id)))
            ->orderBy('created_at')->get();
    }

    public function approve(User $user, Booking $booking): Booking
    {
        if (! $this->canDecide($user, $booking)) {
            abort(403, 'You cannot approve this booking.');
        }

        return DB::transaction(function () use ($user, $booking) {
            $booking = Booking::lockForUpdate()->findOrFail($booking->id);

            $earlier = $this->earlierPending($booking);
            if ($earlier->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'booking' => 'First-come-first-served: request #'.$earlier->first()->id.' for the same room and time was made earlier and is still pending. Decide that one first.',
                ]);
            }

            $conflicts = $this->availability->conflictsFor($booking->room_id, $booking->date, $booking->start_time, $booking->end_time, $booking->id);
            $this->assertNoHardConflict($conflicts);

            if ($booking->status === 'pending_acad') {
                $booking->fill(['acad_approved_by' => $user->id, 'acad_approved_at' => now()]);
            } else {
                $booking->fill(['dept_approved_by' => $user->id, 'dept_approved_at' => now()]);
            }
            $booking->status = 'approved';
            $booking->save();

            // later overlapping requests lose the slot
            Booking::overlapping($booking->room_id, $booking->date->toDateString(), $booking->start_time, $booking->end_time)
                ->where('id', '!=', $booking->id)
                ->whereIn('status', ['pending_acad', 'pending_department'])
                ->update([
                    'status' => 'rejected',
                    'rejected_by' => $user->id,
                    'rejection_reason' => "Room was given to an earlier request (#{$booking->id}).",
                    'updated_at' => now(),
                ]);

            return $booking;
        });
    }

    public function reject(User $user, Booking $booking, string $reason): Booking
    {
        if (! $this->canDecide($user, $booking)) {
            abort(403, 'You cannot reject this booking.');
        }
        $booking->update(['status' => 'rejected', 'rejected_by' => $user->id, 'rejection_reason' => $reason]);
        return $booking;
    }

    public function cancel(User $user, Booking $booking): Booking
    {
        if (! $this->canCancel($user, $booking)) {
            abort(403, 'You cannot cancel this booking.');
        }
        $booking->update(['status' => 'cancelled']);
        return $booking;
    }

    private function assertNoHardConflict(array $conflicts): void
    {
        if ($conflicts['classes']->isNotEmpty()) {
            $c = $conflicts['classes']->first();
            throw ValidationException::withMessages([
                'room_id' => "The room has a scheduled class at that time: {$c->title()} ({$c->department->code}, {$c->timeRange()}).",
            ]);
        }
        if (($conflicts['exams'] ?? collect())->isNotEmpty()) {
            $x = $conflicts['exams']->first();
            throw ValidationException::withMessages([
                'room_id' => "The room is used for an exam at that time: {$x->course_code} ({$x->department->code}, {$x->timeRange()}).",
            ]);
        }
        if ($conflicts['approved']->isNotEmpty()) {
            $b = $conflicts['approved']->first();
            throw ValidationException::withMessages([
                'room_id' => "The room is already booked at that time by {$b->department->code} ({$b->timeRange()}).",
            ]);
        }
    }
}
