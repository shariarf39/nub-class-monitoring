<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Room;
use App\Models\RoomAllocation;
use App\Models\Semester;
use App\Support\RoomCode;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RoomController extends Controller
{
    public function index(Request $request)
    {
        $rooms = Room::with('ownerDepartment')
            ->withCount('schedules')
            ->when($request->input('building'), fn ($q, $b) => $q->where('building', $b))
            ->when($request->input('type'), fn ($q, $t) => $q->where('type', $t))
            ->when($request->input('q'), fn ($q, $s) => $q->where(fn ($q) => $q->where('number', 'like', "%{$s}%")->orWhere('lab_name', 'like', "%{$s}%")))
            ->orderByRaw("FIELD(building,'MB','TB','BASEMENT')")->orderBy('floor')->orderBy('number')
            ->get();

        $summary = Room::selectRaw('building, type, count(*) as n, sum(capacity) as seats')->groupBy('building', 'type')->get();

        return view('admin.rooms.index', compact('rooms', 'summary'));
    }

    public function create()
    {
        return view('admin.rooms.form', ['room' => new Room(['type' => 'classroom', 'building' => 'MB', 'is_active' => true, 'in_capacity' => true]), 'departments' => Department::orderBy('code')->get()]);
    }

    public function store(Request $request)
    {
        $room = Room::create($this->validated($request));
        return redirect()->route('admin.rooms.index')->with('success', "Room {$room->label()} added.");
    }

    public function edit(Room $room)
    {
        return view('admin.rooms.form', ['room' => $room, 'departments' => Department::orderBy('code')->get()]);
    }

    public function update(Request $request, Room $room)
    {
        $room->update($this->validated($request, $room));
        return redirect()->route('admin.rooms.index')->with('success', "Room {$room->label()} updated.");
    }

    public function destroy(Room $room)
    {
        if ($room->schedules()->exists()) {
            $room->update(['is_active' => false]);
            return back()->with('success', 'Room has classes, so it was deactivated instead of deleted.');
        }
        $room->delete();
        return back()->with('success', 'Room deleted.');
    }

    /** Room → department allocation (Day / Evening) for a semester. */
    public function allocations(Request $request)
    {
        $semester = Semester::current();
        $rooms = Room::where('is_active', true)
            ->when($request->input('building'), fn ($q, $b) => $q->where('building', $b))
            ->orderByRaw("FIELD(building,'MB','TB','BASEMENT')")->orderBy('floor')->orderBy('number')->get();
        $alloc = $semester ? RoomAllocation::where('semester_id', $semester->id)->get()->groupBy('room_id') : collect();
        $departments = Department::orderBy('code')->get();

        $summary = $semester
            ? RoomAllocation::with('department')->where('semester_id', $semester->id)->get()
                ->groupBy(fn ($a) => $a->department?->code ?? ($a->note ?: 'Unassigned'))
                ->map(fn ($g) => ['day' => $g->where('shift', 'day')->count(), 'evening' => $g->where('shift', 'evening')->count()])
                ->sortKeys()
            : collect();

        return view('admin.rooms.allocations', compact('semester', 'rooms', 'alloc', 'departments', 'summary'));
    }

    public function saveAllocations(Request $request)
    {
        $semester = Semester::current();
        abort_unless($semester, 404);
        $rows = $request->input('alloc', []);
        foreach ($rows as $roomId => $shifts) {
            foreach (['day', 'evening'] as $shift) {
                $dept = $shifts[$shift] ?? null;
                $note = $shifts[$shift.'_note'] ?? null;
                if (! $dept && ! $note) {
                    // one by one, so each removal is in the activity log
                    RoomAllocation::where(['semester_id' => $semester->id, 'room_id' => $roomId, 'shift' => $shift])->get()->each->delete();
                    continue;
                }
                RoomAllocation::updateOrCreate(
                    ['semester_id' => $semester->id, 'room_id' => (int) $roomId, 'shift' => $shift],
                    ['department_id' => $dept ?: null, 'note' => $note ?: null]
                );
            }
        }
        return back()->with('success', 'Room allocations saved for '.$semester->name.'.');
    }

    private function validated(Request $request, ?Room $room = null): array
    {
        $data = $request->validate([
            'number' => ['required', 'string', 'max:20'],
            'building' => ['required', Rule::in(array_keys(RoomCode::BUILDINGS))],
            'floor' => ['nullable', 'integer', 'min:0', 'max:30'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'type' => ['required', Rule::in(['classroom', 'lab'])],
            'lab_name' => ['nullable', 'string', 'max:150'],
            'owner_department_id' => ['nullable', 'exists:departments,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $data['number'] = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $data['number']));
        $data['is_active'] = $request->boolean('is_active');
        $data['in_capacity'] = $request->boolean('in_capacity');

        $building = preg_match('/^S?B\d/', $data['number']) ? 'BASEMENT' : $data['building'];
        $exists = Room::where('number', $data['number'])->where('building', $building)
            ->when($room, fn ($q) => $q->where('id', '!=', $room->id))->exists();
        if ($exists) {
            throw \Illuminate\Validation\ValidationException::withMessages(['number' => 'A room with this number already exists in that building.']);
        }

        return $data;
    }
}
