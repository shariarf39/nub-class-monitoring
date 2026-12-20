<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Department;
use App\Models\Room;
use App\Models\TimeSlot;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    public function __construct(private BookingService $bookings) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $deptIds = $user->managedDepartmentIds();

        $list = Booking::with(['room', 'department', 'requester'])
            ->when(! $user->hasGlobalAccess(), fn ($q) => $q->whereIn('department_id', $deptIds))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('when') !== 'past', fn ($q) => $q->whereDate('date', '>=', today()), fn ($q) => $q->whereDate('date', '<', today()))
            ->orderBy('date')->orderBy('start_time')
            ->paginate(30)->withQueryString();

        return view('bookings.index', ['bookings' => $list]);
    }

    public function approvals(Request $request)
    {
        $user = $request->user();
        $deptIds = $user->managedDepartmentIds();

        $pending = Booking::with(['room', 'department', 'requester'])
            ->where(function ($q) use ($user, $deptIds) {
                $q->whereRaw('1 = 0');
                if ($user->hasGlobalAccess()) {
                    $q->orWhere('status', 'pending_acad');
                }
                if ($user->isDeptAdmin() || $user->isSuperAdmin()) {
                    $q->orWhere(fn ($q) => $q->where('status', 'pending_department')->whereIn('department_id', $deptIds));
                }
            })
            ->orderBy('created_at')->get();

        $pending->each(fn ($b) => $b->queueAhead = $this->bookings->earlierPending($b)->count());

        return view('bookings.approvals', compact('pending'));
    }

    public function create(Request $request, AvailabilityService $availability)
    {
        $user = $request->user();
        $date = $request->filled('date') ? Carbon::parse($request->input('date')) : today();
        $roomId = $request->integer('room_id') ?: null;
        $conflicts = null;
        if ($roomId && $request->filled('start_time') && $request->filled('end_time')) {
            $conflicts = $availability->conflictsFor($roomId, $date, $request->input('start_time'), $request->input('end_time'));
        }

        return view('bookings.create', [
            'rooms' => Room::where('is_active', true)->orderByRaw("FIELD(building,'MB','TB','BASEMENT')")->orderBy('number')->get(),
            'departments' => Department::whereIn('id', $user->managedDepartmentIds())->orderBy('code')->get(),
            'slots' => TimeSlot::ordered(),
            'date' => $date,
            'roomId' => $roomId,
            'conflicts' => $conflicts,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'room_id' => ['required', 'exists:rooms,id'],
            'department_id' => ['required', 'exists:departments,id'],
            'date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i,H:i:s'],
            'end_time' => ['required', 'date_format:H:i,H:i:s'],
            'purpose' => ['required', Rule::in(array_keys(Booking::PURPOSES))],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'expected_attendees' => ['nullable', 'integer', 'min:1', 'max:2000'],
        ]);

        $booking = $this->bookings->create($request->user(), $data);
        $ahead = $this->bookings->earlierPending($booking)->count();

        $msg = $booking->status === 'pending_department'
            ? 'Booking created. The department must now approve it.'
            : 'Booking request sent to ACAD for approval.';
        if ($ahead) {
            $msg .= " Note: {$ahead} earlier request(s) for the same room/time are ahead of you (first come, first served).";
        }

        return redirect()->route('bookings.show', $booking)->with('success', $msg);
    }

    public function show(Request $request, Booking $booking, AvailabilityService $availability)
    {
        $user = $request->user();
        abort_unless($user->hasGlobalAccess() || $user->canManageDepartment($booking->department_id), 403);
        $booking->load(['room', 'department', 'requester', 'acadApprover', 'deptApprover', 'rejecter']);

        return view('bookings.show', [
            'booking' => $booking,
            'canDecide' => $this->bookings->canDecide($user, $booking),
            'canCancel' => $this->bookings->canCancel($user, $booking),
            'earlier' => $booking->isPending() ? $this->bookings->earlierPending($booking) : collect(),
        ]);
    }

    public function approve(Request $request, Booking $booking)
    {
        $this->bookings->approve($request->user(), $booking);
        return back()->with('success', "Booking #{$booking->id} approved.");
    }

    public function reject(Request $request, Booking $booking)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->bookings->reject($request->user(), $booking, $data['reason']);
        return back()->with('success', "Booking #{$booking->id} rejected.");
    }

    public function cancel(Request $request, Booking $booking)
    {
        $this->bookings->cancel($request->user(), $booking);
        return back()->with('success', "Booking #{$booking->id} cancelled.");
    }
}
