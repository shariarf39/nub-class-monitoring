<?php

namespace App\Support;

use App\Models\Department;
use App\Models\Semester;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The filter bar shared by the dashboard, analytics and department report:
 * department, period (typical week, one date or a date range), building, room type and shift.
 */
class DashFilters
{
    public const SHIFTS = ['day' => 'Day slots', 'evening' => 'Evening slots'];

    /**
     * @return array{department_id:?int,building:?string,type:?string,shift:?string,from:?Carbon,to:?Carbon,dated:bool,own:?array}
     */
    public static function from(Request $request, ?int $forceDepartment = null): array
    {
        $user = $request->user();
        $own = self::ownDepartments($user);
        $dept = $forceDepartment ?? ($request->integer('department_id') ?: null);
        if ($own !== null && $forceDepartment === null) {
            abort_if(! $own, 403, 'No department is assigned to you.');
            $dept = in_array($dept, $own, true) ? $dept : $own[0];
        }

        $from = self::date($request->input('from'));
        $to = self::date($request->input('to')) ?? $from;
        $from ??= $to;
        if ($from && $to && $to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        return [
            'department_id' => $dept,
            'building' => array_key_exists($request->input('building'), RoomCode::BUILDINGS) ? $request->input('building') : null,
            'type' => in_array($request->input('type'), ['classroom', 'lab'], true) ? $request->input('type') : null,
            'shift' => array_key_exists($request->input('shift'), self::SHIFTS) ? $request->input('shift') : null,
            'from' => $from,
            'to' => $to,
            'dated' => $from !== null,
            'own' => $own,
        ];
    }

    /** Department heads only see their own department(s); null = may see everything. */
    public static function ownDepartments(User $user): ?array
    {
        return $user->isDeptAdmin() && ! $user->hasGlobalAccess() ? $user->managedDepartmentIds() : null;
    }

    /** Departments a user may pick in the filter bar. */
    public static function departmentOptions(User $user): Collection
    {
        $own = self::ownDepartments($user);
        return Department::when($own !== null, fn ($q) => $q->whereIn('id', $own))->orderBy('code')->get();
    }

    /** Quick period buttons: label => [from, to]. */
    public static function quickRanges(?Semester $semester): array
    {
        $today = today();
        $weekStart = $today->copy();
        while ($weekStart->dayOfWeek !== Carbon::SATURDAY) {
            $weekStart->subDay();
        }
        $ranges = [
            'Today' => [$today, $today],
            'This week' => [$weekStart, $weekStart->copy()->addDays(6)],
            'Next week' => [$weekStart->copy()->addDays(7), $weekStart->copy()->addDays(13)],
            'This month' => [$today->copy()->startOfMonth(), $today->copy()->endOfMonth()],
        ];
        if ($semester?->start_date && $semester?->end_date) {
            $ranges['Whole semester'] = [$semester->start_date->copy(), $semester->end_date->copy()];
        }
        return array_map(fn ($r) => [$r[0]->toDateString(), $r[1]->toDateString()], $ranges);
    }

    private static function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('Y-m-d', $value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
