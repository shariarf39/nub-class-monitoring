<?php

namespace App\Http\Controllers;

use App\Models\Semester;
use App\Models\TimeSlot;
use App\Services\AvailabilityService;
use App\Support\Days;
use App\Support\Time;
use Carbon\Carbon;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /** Public free-room finder. */
    public function index(Request $request, AvailabilityService $availability)
    {
        $semester = Semester::current();
        $slots = TimeSlot::ordered();

        $mode = $request->input('mode', 'date'); // date | weekday
        $date = null;
        if ($mode === 'date') {
            $date = $request->filled('date') ? Carbon::parse($request->input('date')) : today();
            $day = Days::fromDate($date);
        } else {
            $day = Days::parse($request->input('day')) ?? Days::fromDate(today());
        }

        // time window: chosen slot, custom times, or the slot running now / next
        $slot = $request->filled('slot') ? $slots->firstWhere('id', $request->integer('slot')) : null;
        if ($request->filled('start_time') && $request->filled('end_time') && ! $slot) {
            $start = Time::toMinutes(Time::normalize($request->input('start_time')));
            $end = Time::toMinutes(Time::normalize($request->input('end_time')));
        } else {
            if (! $slot) {
                $nowMin = now()->hour * 60 + now()->minute;
                $slot = $slots->first(fn ($s) => $s->endMinutes() > $nowMin) ?? $slots->first();
            }
            $start = $slot?->startMinutes() ?? 480;
            $end = $slot?->endMinutes() ?? 560;
        }
        if ($end <= $start) {
            $end = $start + 60;
        }

        $filters = [
            'building' => $request->input('building'),
            'type' => $request->input('type'),
            'min_capacity' => $request->integer('min_capacity') ?: null,
        ];

        $result = $semester
            ? $availability->search($semester, $day, $start, $end, $date, $filters)
            : ['free' => collect(), 'busy' => collect()];

        // over a long time few rooms are free all through: also count the free rooms of each slot inside it
        $perSlot = [];
        if ($semester && $end - $start > 90) {
            foreach ($slots as $s) {
                if ($s->startMinutes() < $start || $s->endMinutes() > $end || \App\Support\Breaks::nameFor($day, $s)) {
                    continue;
                }
                $f = $availability->search($semester, $day, $s->startMinutes(), $s->endMinutes(), $date, $filters)['free'];
                $perSlot[] = ['slot' => $s, 'classrooms' => $f->where('type', '!=', 'lab')->count(), 'labs' => $f->where('type', 'lab')->count()];
            }
        }

        $outside = $date && $semester && ! $semester->contains($date);

        return view('public.search', [
            'semester' => $semester,
            'slots' => $slots,
            'slot' => $slot,
            'mode' => $mode,
            'date' => $date,
            'day' => $day,
            'start' => Time::fromMinutes($start),
            'end' => Time::fromMinutes($end),
            'filters' => $filters,
            'free' => $result['free'],
            'busy' => $result['busy'],
            'parity' => $date && $semester ? $semester->weekParity($date) : null,
            'weekNo' => $date && $semester ? $semester->weekNumber($date) : null,
            'outside' => $outside,
            'perSlot' => $perSlot,
        ]);
    }

    public function switchSemester(Request $request)
    {
        $request->validate(['semester_id' => ['required', 'exists:semesters,id']]);
        session(['semester_id' => (int) $request->input('semester_id')]);
        return back();
    }
}
