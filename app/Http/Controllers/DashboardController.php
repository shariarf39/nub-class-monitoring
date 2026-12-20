<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\ClassSchedule;
use App\Models\Department;
use App\Models\Semester;
use App\Services\AnalyticsService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request, AnalyticsService $analytics)
    {
        $user = $request->user();
        $semester = Semester::current();

        // VC goes straight to the full analytics dashboard
        if ($user->isVc()) {
            return redirect()->route('analytics', $request->only('department_id'));
        }

        $deptIds = $user->managedDepartmentIds();
        $departments = Department::whereIn('id', $deptIds)->orderBy('code')->get();

        $pendingForMe = Booking::with(['room', 'department'])
            ->where(function ($q) use ($user, $deptIds) {
                if ($user->hasGlobalAccess()) {
                    $q->where('status', 'pending_acad');
                }
                if ($user->isDeptAdmin() || $user->isSuperAdmin()) {
                    $q->orWhere(fn ($q) => $q->where('status', 'pending_department')->whereIn('department_id', $deptIds));
                }
            })
            ->orderBy('created_at')->limit(10)->get();

        $myBookings = Booking::with(['room', 'department'])
            ->when(! $user->hasGlobalAccess(), fn ($q) => $q->whereIn('department_id', $deptIds))
            ->whereDate('date', '>=', today())
            ->orderBy('date')->orderBy('start_time')->limit(10)->get();

        // Department heads see only their own department (they choose among theirs if they hold several);
        // ACAD / super admin see the whole university and can pick any department for the heatmap.
        $own = $user->isDeptAdmin() && ! $user->hasGlobalAccess();
        $heatDept = $request->integer('department_id') ?: null;
        if ($own && ! in_array($heatDept, $deptIds, true)) {
            $heatDept = $deptIds[0] ?? null;
        }
        if ($own && ! $heatDept) {
            $stats = $heat = null;
        } elseif ($own) {
            $stats = $heat = $semester ? $analytics->build($semester, ['department_id' => $heatDept]) : null;
        } else {
            $stats = $semester ? $analytics->build($semester) : null;
            $heat = $stats && $heatDept ? $analytics->build($semester, ['department_id' => $heatDept]) : $stats;
        }
        $deptRows = collect();
        if ($stats && $own && count($deptIds) > 1) {
            foreach ($deptIds as $id) {
                $deptRows = $deptRows->merge($id === $heatDept ? $stats['departments'] : $analytics->build($semester, ['department_id' => $id])['departments']);
            }
        } elseif ($stats) {
            $deptRows = $stats['departments']->filter(fn ($r) => in_array($r['department']->id, $deptIds, true))->values();
        }
        $pickerDepartments = Department::whereIn('id', $own ? $deptIds : Department::pluck('id'))->orderBy('code')->get();

        $classCounts = $semester
            ? ClassSchedule::where('semester_id', $semester->id)->whereIn('department_id', $deptIds)
                ->selectRaw('department_id, count(*) as n')->groupBy('department_id')->pluck('n', 'department_id')
            : collect();

        // classrooms allocated to every department (shown to all signed-in staff)
        $allocSummary = $semester
            ? \App\Models\RoomAllocation::with(['room', 'department'])->where('semester_id', $semester->id)
                ->whereNotNull('department_id')->whereHas('room', fn ($q) => $q->where('is_active', true))
                ->when($own, fn ($q) => $q->whereIn('department_id', $deptIds))->get()
                ->groupBy('department_id')->map(fn ($g) => [
                    'department' => $g->first()->department,
                    'classrooms' => $g->filter(fn ($a) => $a->room->type === 'classroom')->unique('room_id')->count(),
                    'labs' => $g->filter(fn ($a) => $a->room->type === 'lab')->unique('room_id')->count(),
                ])->sortByDesc('classrooms')->values()
            : collect();

        return view('dashboard', compact('user', 'semester', 'departments', 'pendingForMe', 'myBookings', 'stats', 'heat', 'own', 'pickerDepartments', 'deptRows', 'classCounts', 'allocSummary'));
    }
}
