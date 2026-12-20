<?php

namespace App\Http\Controllers;

use App\Models\ClassSchedule;
use App\Models\Department;
use App\Models\Room;
use App\Models\RoomAllocation;
use App\Models\Semester;
use App\Support\RoomOwners;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Departments set which classrooms are theirs (per semester and shift).
 * A department head can take a room nobody holds and release its own rooms;
 * ACAD / super admin can also move a room from one department to another.
 */
class MyRoomsController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $semester = Semester::current();
        abort_unless($semester, 404);
        $departments = Department::whereIn('id', $user->managedDepartmentIds())->orderBy('code')->get();
        abort_if($departments->isEmpty(), 403, 'No department is assigned to you.');
        $department = $departments->firstWhere('id', $request->integer('department_id')) ?? $departments->first();
        $shift = $request->input('shift') === 'evening' ? 'evening' : ($request->has('shift') ? 'day' : ($department->shift === 'evening' ? 'evening' : 'day'));

        $rooms = Room::where('is_active', true)
            ->when($request->input('building'), fn ($q, $b) => $q->where('building', $b))
            ->when($request->input('type'), fn ($q, $t) => $q->where('type', $t))
            ->orderByRaw("FIELD(building,'MB','TB','BASEMENT')")->orderBy('floor')->orderBy('number')->get();
        $allocs = RoomAllocation::with('department')->where('semester_id', $semester->id)->get();
        $byRoom = $allocs->where('shift', $shift)->keyBy('room_id');
        $mine = $allocs->where('department_id', $department->id)->load('room')
            ->sortBy(fn ($a) => $a->shift.'|'.$a->room?->building.'|'.str_pad((string) $a->room?->number, 6, '0', STR_PAD_LEFT));
        // how many of this department's classes already run in each room (helps choose)
        $usage = ClassSchedule::where('semester_id', $semester->id)->where('department_id', $department->id)
            ->selectRaw('room_id, count(*) n')->groupBy('room_id')->pluck('n', 'room_id');

        return view('rooms.mine', [
            'semester' => $semester,
            'departments' => $departments,
            'department' => $department,
            'shift' => $shift,
            'rooms' => $rooms,
            'byRoom' => $byRoom,
            'mine' => $mine,
            'usage' => $usage,
            'canMove' => $user->hasGlobalAccess(),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $semester = Semester::current();
        abort_unless($semester, 404);
        $data = $request->validate([
            'department_id' => ['required', 'exists:departments,id'],
            'shift' => ['required', Rule::in(['day', 'evening'])],
            'room_ids' => ['required', 'array', 'min:1'],
            'room_ids.*' => ['integer', 'exists:rooms,id'],
        ], ['room_ids.required' => 'Tick at least one room.']);
        $deptId = (int) $data['department_id'];
        abort_unless($user->canManageDepartment($deptId), 403, 'This department is not assigned to you.');

        $added = 0;
        $moved = [];
        $refused = [];
        foreach (array_unique($data['room_ids']) as $roomId) {
            $current = RoomAllocation::with(['department', 'room'])->where(['semester_id' => $semester->id, 'room_id' => $roomId, 'shift' => $data['shift']])->first();
            if ($current?->department_id === $deptId) {
                continue;
            }
            if ($current?->department_id && ! $user->hasGlobalAccess()) {
                $refused[] = $current->room->label().' ('.$current->department->code.')';
                continue;
            }
            if ($current?->department_id) {
                $moved[] = $current->room->label().' from '.$current->department->code;
            }
            RoomAllocation::updateOrCreate(
                ['semester_id' => $semester->id, 'room_id' => $roomId, 'shift' => $data['shift']],
                ['department_id' => $deptId, 'note' => null],
            );
            $added++;
        }
        RoomOwners::forget();

        $code = Department::find($deptId)->code;
        $msg = $added ? "{$added} ".str('room')->plural($added)." allocated to {$code} ({$data['shift']} shift)." : 'No room changed.';
        if ($moved) {
            $msg .= ' Moved: '.implode(', ', $moved).'.';
        }
        $back = redirect()->route('my-rooms', ['department_id' => $deptId, 'shift' => $data['shift']]);
        if ($refused) {
            $back->with('error', 'Already allocated to another department (ask ACAD to move them): '.implode(', ', $refused).'.');
        }
        return $back->with('success', $msg);
    }

    public function destroy(Request $request, RoomAllocation $allocation)
    {
        abort_unless($allocation->department_id && $request->user()->canManageDepartment($allocation->department_id), 403);
        $label = $allocation->room?->label();
        $code = $allocation->department?->code;
        $allocation->delete();
        RoomOwners::forget();
        return back()->with('success', "{$label} is no longer allocated to {$code} ({$allocation->shift} shift).");
    }
}
