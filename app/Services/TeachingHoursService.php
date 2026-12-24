<?php

namespace App\Services;

use App\Models\ClassSchedule;
use App\Models\SectionEnrollment;
use App\Models\Semester;
use App\Models\TimeSlot;
use App\Support\Days;
use App\Support\Time;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Teaching hours from the routine: how long and how much each department teaches.
 *
 * Hours are per week. A class held every week counts its full length; a lab held only in odd or
 * even weeks counts half (it runs every other week). "Class hours" add up every class in the
 * routine (each section counts); "room hours" count a room once when sections sit together.
 * Semester hours = weekly hours x teaching weeks.
 */
class TeachingHoursService
{
    public const LENGTHS = [50, 60, 80, 90, 100, 120, 180];

    /**
     * @param  array{departments?:?array, department_id?:?int, shift?:?string, day?:?string, building?:?string, type?:?string, class_type?:?string, q?:?string}  $f
     */
    public function build(Semester $semester, array $f = [], ?int $weeks = null): array
    {
        $weeks ??= self::weeks($semester);
        // cached until the routine, the course titles or the departments change
        $key = 'hours:'.md5(json_encode([$semester->id, $f, $weeks,
            ClassSchedule::where('semester_id', $semester->id)->selectRaw('count(*) n, max(id) i, max(updated_at) u, sum(room_id) r, sum(time_to_sec(end_time) - time_to_sec(start_time)) m')->first()?->toArray(),
            SectionEnrollment::where('semester_id', $semester->id)->selectRaw('count(*) n, max(updated_at) u')->first()?->toArray(),
            \App\Models\Department::selectRaw('count(*) n, max(updated_at) u')->first()?->toArray(),
            \App\Models\Room::selectRaw('max(updated_at) u, count(*) n')->first()?->toArray(),
            \App\Models\TimeSlot::selectRaw('max(updated_at) u, count(*) n')->first()?->toArray(),
        ]));
        $store = config('cache.default') === 'array' ? \Illuminate\Support\Facades\Cache::store('array') : \Illuminate\Support\Facades\Cache::store('file');
        return $store->remember($key, now()->addDay(), fn () => $this->compute($semester, $f, $weeks));
    }

    private function compute(Semester $semester, array $f, int $weeks): array
    {
        $q = mb_strtolower(trim((string) ($f['q'] ?? '')));

        // plain objects: reading model attributes thousands of times is slow
        $classes = ClassSchedule::with(['room', 'department'])->where('semester_id', $semester->id)->get()
            ->filter(fn (ClassSchedule $c) => $c->department !== null)
            ->map(function (ClassSchedule $c) {
                $s = Time::toMinutes($c->start_time);
                $e = Time::toMinutes($c->end_time);
                $w = $c->week_pattern === 'all' ? 1.0 : 0.5; // odd/even weeks: every other week
                return (object) [
                    'department_id' => $c->department_id, 'department' => $c->department, 'shift' => $c->department->shift,
                    'room_id' => $c->room_id, 'room' => $c->room, 'building' => $c->room?->building, 'room_type' => $c->room?->type,
                    'day' => $c->day, 'section' => (string) $c->section, 'faculty' => (string) $c->faculty, 'class_type' => $c->class_type,
                    'week_pattern' => $c->week_pattern, '_s' => $s, '_e' => $e, '_min' => max(0, $e - $s), '_w' => $w,
                    '_h' => max(0, $e - $s) / 60 * $w, '_lab' => $c->class_type === 'lab',
                    '_code' => SectionEnrollment::normaliseCode($c->course_code),
                    'start' => $c->start_time, 'end' => $c->end_time,
                ];
            })
            ->filter(function ($c) use ($f, $q) {
                return (($f['departments'] ?? null) === null || in_array($c->department_id, $f['departments'], true))
                    && (empty($f['department_id']) || $c->department_id === (int) $f['department_id'])
                    && (empty($f['shift']) || $c->shift === $f['shift'])
                    && (empty($f['day']) || $c->day === $f['day'])
                    && (empty($f['building']) || $c->building === $f['building'])
                    && (empty($f['type']) || $c->room_type === $f['type'])
                    && (empty($f['class_type']) || $c->class_type === $f['class_type'])
                    && ($q === '' || str_contains(mb_strtolower($c->_code.' '.str_replace(' ', '', $c->_code).' '.$c->section.' '.$c->faculty), $q));
            })->values();

        $titles = SectionEnrollment::where('semester_id', $semester->id)->get(['department_id', 'course_code', 'course_title'])
            ->mapWithKeys(fn ($e) => [$e->department_id.'|'.$e->course_code => $e->course_title])->all();

        $departments = $classes->groupBy('department_id')->map(fn ($g) => $this->summary($g, $weeks))
            ->sortBy(fn ($r) => $r['department']->code)->values();

        $total = $classes->isNotEmpty() ? $this->summary($classes, $weeks) : null;

        // ranks by weekly hours (rows stay alphabetical)
        $rank = $departments->sortByDesc('hours')->keys()->values()->flip()->map(fn ($i) => $i + 1);
        $departments = $departments->map(fn ($r, $k) => $r + ['rank' => $rank[$k]]);

        // courses
        $courses = $classes->groupBy(fn ($c) => $c->department_id.'|'.$c->_code)->map(function ($g, $key) use ($titles) {
            $first = $g->first();
            $theory = $g->where('_lab', false)->sum('_h');
            $lab = $g->where('_lab', true)->sum('_h');
            $sections = $g->pluck('section')->unique()->sort()->values();
            return [
                'department' => $first->department, 'code' => $first->_code, 'title' => $titles[$key] ?? null,
                'classes' => $g->sum('_w'), 'theory' => $theory, 'lab' => $lab, 'hours' => $theory + $lab,
                'sections' => $sections, 'per_section' => $sections->count() ? ($theory + $lab) / $sections->count() : 0,
                'length' => (int) round($g->avg('_min')), 'kind' => $theory && $lab ? 'Theory + lab' : ($lab ? 'Lab' : 'Theory'),
                'days' => $g->pluck('day')->unique()->sortBy(fn ($d) => Days::order($d))->map(fn ($d) => Days::short($d))->values(),
                'teachers' => $g->pluck('faculty')->filter()->unique()->values(),
                'kinds' => $this->kinds($g, $sections->count()),
            ];
        })->sortBy(fn ($r) => [$r['department']->code, $r['code']])->values();

        // department x day
        $byDay = [];
        foreach ($classes as $c) {
            $byDay[$c->department->code][$c->day] = ($byDay[$c->department->code][$c->day] ?? 0) + $c->_h;
            $byDay['ALL'][$c->day] = ($byDay['ALL'][$c->day] ?? 0) + $c->_h;
        }
        ksort($byDay);

        // time slots: hours of classes inside each slot
        $slots = TimeSlot::ordered();
        $bySlot = [];
        $slotMin = $slots->map(fn ($sl) => [$sl->id, $sl->startMinutes(), $sl->endMinutes()])->all();
        foreach ($classes as $c) {
            foreach ($slotMin as [$id, $ss, $se]) {
                $o = min($c->_e, $se) - max($c->_s, $ss);
                if ($o > 0) {
                    $k = $c->_lab ? 'lab' : 'theory';
                    $bySlot[$id][$k] = ($bySlot[$id][$k] ?? 0) + $o / 60 * $c->_w;
                }
            }
        }

        // class lengths
        $lengths = [];
        foreach ($classes as $c) {
            $len = $c->_min;
            $lengths[$len] ??= ['theory' => 0, 'lab' => 0];
            $lengths[$len][$c->_lab ? 'lab' : 'theory'] += $c->_w;
        }
        ksort($lengths);

        // buildings and room types
        $places = $classes->groupBy(fn ($c) => ($c->room?->buildingLabel() ?? 'No room').'|'.($c->room_type ?? '-'))
            ->map(fn ($g, $k) => ['building' => explode('|', $k)[0], 'type' => explode('|', $k)[1],
                'hours' => $g->sum('_h'), 'theory' => $g->where('_lab', false)->sum('_h'), 'lab' => $g->where('_lab', true)->sum('_h'),
                'classes' => $g->sum('_w'), 'rooms' => $g->pluck('room_id')->unique()->count()])
            ->sortKeys()->values();

        return compact('weeks', 'total', 'departments', 'courses', 'byDay', 'slots', 'bySlot', 'lengths', 'places');
    }

    private function summary(Collection $g, int $weeks): array
    {
        $theory = $g->where('_lab', false);
        $lab = $g->where('_lab', true);
        $hours = $g->sum('_h');
        // a room counted once when sections sit together
        $roomHours = $g->unique(fn ($c) => $c->room_id.'|'.$c->day.'|'.$c->_s.'|'.$c->_e.'|'.$c->week_pattern)->sum('_h');
        $perDay = $g->groupBy('day')->map->sum('_h');
        $evening = $g->filter(fn ($c) => $c->_s >= Time::toMinutes('17:20'))->sum('_h');
        $courses = $g->pluck('_code')->unique()->count();

        return [
            'department' => $g->first()->department,
            'classes' => $g->sum('_w'),
            'hours' => $hours,
            'theory' => $theory->sum('_h'),
            'lab' => $lab->sum('_h'),
            'theory_classes' => $theory->sum('_w'),
            'lab_classes' => $lab->sum('_w'),
            'lab_share' => $hours ? (int) round($lab->sum('_h') * 100 / $hours) : 0,
            'room_hours' => $roomHours,
            'combined' => $hours - $roomHours,
            'semester' => $hours * $weeks,
            'semester_theory' => $theory->sum('_h') * $weeks,
            'semester_lab' => $lab->sum('_h') * $weeks,
            'courses' => $courses,
            'theory_courses' => $theory->pluck('_code')->unique()->count(),
            'lab_courses' => $lab->pluck('_code')->unique()->count(),
            'sections' => $g->map(fn ($c) => $c->_code.'|'.$c->section)->unique()->count(),
            'per_course' => $courses ? $hours / $courses : 0,
            'avg_theory' => $theory->count() ? (int) round($theory->avg('_min')) : null,
            'avg_lab' => $lab->count() ? (int) round($lab->avg('_min')) : null,
            'theory_len' => self::mode($theory),
            'lab_len' => self::mode($lab),
            'theory_lens' => $theory->countBy('_min')->sortKeys()->all(),
            'lab_lens' => $lab->countBy('_min')->sortKeys()->all(),
            'days' => $perDay->count(),
            'busiest' => $perDay->sortDesc()->keys()->first(),
            'busiest_hours' => $perDay->max() ?? 0,
            'evening' => $evening,
            'rooms' => $g->pluck('room_id')->unique()->count(),
            'teachers' => $g->pluck('faculty')->filter()->unique()->count(),
            'alternate' => $g->where('week_pattern', '!=', 'all')->count(),
            'first' => $g->min('_s'),
            'last' => $g->max('_e'),
        ];
    }

    /** The most common class length in minutes. */
    private static function mode(Collection $g): ?int
    {
        return $g->isEmpty() ? null : (int) $g->countBy('_min')->sortDesc()->keys()->first();
    }

    /**
     * Per kind (theory / lab) of one course: how long one class is, its times in the routine,
     * and how many classes and hours one section gets a week.
     */
    private function kinds(Collection $g, int $sections): array
    {
        $out = [];
        foreach (['theory' => $g->where('_lab', false), 'lab' => $g->where('_lab', true)] as $kind => $k) {
            if ($k->isEmpty()) {
                continue;
            }
            $secs = max(1, $k->pluck('section')->unique()->count());
            $out[$kind] = [
                'length' => self::mode($k),
                'lengths' => $k->pluck('_min')->unique()->sort()->values()->all(),
                'times' => $k->map(fn ($c) => Time::range($c->start, $c->end))->unique()->values()
                    ->sortBy(fn ($r) => $k->firstWhere(fn ($c) => Time::range($c->start, $c->end) === $r)->_s)->values()->all(),
                'per_section' => $k->sum('_w') / $secs,          // classes a week for one section
                'hours_per_section' => $k->sum('_h') / $secs,    // hours a week for one section
                'alternate' => $k->contains(fn ($c) => $c->week_pattern !== 'all'),
            ];
        }
        return $out;
    }

    /** Teaching weeks in the semester (whole weeks from the start date to the end date). */
    public static function weeks(Semester $semester): int
    {
        if (! $semester->start_date || ! $semester->end_date) {
            return 14;
        }
        $days = Carbon::parse($semester->start_date)->diffInDays(Carbon::parse($semester->end_date)) + 1;
        return max(1, (int) floor($days / 7));
    }

    /** "12.5" -> "12h 30m" */
    public static function hm(float $hours): string
    {
        $m = (int) round($hours * 60);
        if ($m < 60) {
            return $m.'m';
        }
        return intdiv($m, 60).'h'.($m % 60 ? ' '.str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT).'m' : '');
    }
}
