<?php

namespace App\Http\Controllers;

use App\Models\Semester;
use App\Models\TimeSlot;
use App\Services\AvailabilityService;
use App\Support\Days;
use App\Support\Time;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Live view: what is happening on campus right now (or at a chosen date and time). */
class NowController extends Controller
{
    public function index(Request $request, AvailabilityService $availability)
    {
        $at = $request->filled('at') ? Carbon::parse($request->input('at')) : now();
        $semester = Semester::where('start_date', '<=', $at->toDateString())->where('end_date', '>=', $at->toDateString())
            ->orderByDesc('is_active')->first() ?? Semester::current();
        $day = Days::fromDate($at);
        $minute = $at->hour * 60 + $at->minute;

        $classes = $semester ? $availability->classesOn($semester, $day, $at) : collect();
        $bookings = $availability->bookingsOn($at);
        $running = $classes->filter(fn ($c) => $c->startMinutes() <= $minute && $c->endMinutes() > $minute)->sortBy(fn ($c) => $c->room?->code)->values();
        $next = $classes->filter(fn ($c) => $c->startMinutes() > $minute)->sortBy('start_time');
        $nextStart = $next->first()?->start_time;
        $startingNext = $nextStart ? $next->where('start_time', $nextStart)->values() : collect();
        $bookingsNow = $bookings->filter(fn ($b) => $b->startMinutes() <= $minute && $b->endMinutes() > $minute)->values();
        $exams = $availability->examsOn($at);
        $examsNow = $exams->filter(fn ($x) => $x->startMinutes() <= $minute && $x->endMinutes() > $minute)->values();

        $rooms = $availability->rooms();
        $busy = $running->pluck('room_id')->merge($bookingsNow->pluck('room_id'))->merge($examsNow->pluck('room_id'))->unique()->flip();
        $free = $rooms->reject(fn ($r) => $busy->has($r->id));

        $slot = TimeSlot::ordered()->first(fn ($s) => $s->startMinutes() <= $minute && Time::toMinutes($s->end_time) > $minute);

        return view('now', [
            'at' => $at,
            'semester' => $semester,
            'day' => $day,
            'inSemester' => $semester?->contains($at),
            'slot' => $slot,
            'running' => $running,
            'startingNext' => $startingNext,
            'nextStart' => $nextStart,
            'bookingsNow' => $bookingsNow,
            'todayBookings' => $bookings,
            'examsNow' => $examsNow,
            'todayExams' => $exams,
            'cancelledToday' => $availability->cancellationsOn($at),
            // free classrooms and free labs are listed apart
            'freeByBuilding' => $free->where('type', '!=', 'lab')->groupBy('building'),
            'freeLabsByBuilding' => $free->where('type', 'lab')->groupBy('building'),
            'roomTotal' => $rooms->where('type', '!=', 'lab')->count(),
            'freeTotal' => $free->where('type', '!=', 'lab')->count(),
            'labTotal' => $rooms->where('type', 'lab')->count(),
            'freeLabTotal' => $free->where('type', 'lab')->count(),
            'classesToday' => $classes->count(),
            'byDept' => $running->groupBy(fn ($c) => $c->department->code)->map->count()->sortKeys(SORT_NATURAL | SORT_FLAG_CASE),
        ]);
    }
}
