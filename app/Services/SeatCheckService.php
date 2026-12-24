<?php

namespace App\Services;

use App\Models\ClassSchedule;
use App\Models\Room;
use App\Models\RoomAllocation;
use App\Models\SectionEnrollment;
use App\Models\Semester;
use App\Models\TimeSlot;
use App\Support\Breaks;
use App\Support\Hours;
use App\Support\Days;
use App\Support\Time;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Seat check: do the registered students of each class fit in the room it is held in?
 *
 * A "sitting" is one room at one time (same room, day, start, end and week pattern). Classes held
 * together in a room (combined sections, two lab groups) are one sitting: their students add up.
 *
 * Routine sections are matched to the registration list of the same department and course:
 *  - "2A (A,B)", "1(O)"  -> the sections in brackets (lab groups)
 *  - "7A", "A"           -> the letter
 *  - "8AA", "8AB"        -> the last letter, when the course has that section
 *  - "1", "10ATEX"       -> the whole course (all its sections)
 * A course with a single section always matches it.
 *
 * Overloaded sittings get a move plan: a free room at the same time, of the same kind (lab or
 * classroom), big enough, preferring the department's own rooms, the same building and the
 * smallest room that fits. Rooms are handed out greedily (largest overload first), so two
 * classes are never sent to the same room. When no room is free, a swap with a class in a bigger
 * room that fits in this room is offered instead.
 */
class SeatCheckService
{
    public const VERSION_KEY = 'seatcheck.version';

    public const UNDER = 50; // % below which a fitting room is "underused"

    /** Fill bands for the distribution (% of seats taken). */
    public const BANDS = [
        'lt25' => [0, 24, 'under 25%'], 'lt50' => [25, 49, '25–49%'], 'lt75' => [50, 74, '50–74%'], 'lt90' => [75, 89, '75–89%'],
        'full' => [90, 100, '90–100%'], 'over25' => [101, 125, '101–125%'], 'over50' => [126, 100000, 'over 125%'],
    ];

    public const NEAR = 90; // % of seats from which a room counts as "full"

    private ?array $byDay = null;

    private ?Collection $slots = null;

    public const STATUSES = [
        'over' => ['Overloaded', 'more students than seats', 'danger', 'exclamation-octagon-fill'],
        'near' => ['Full', self::NEAR.'–100% of seats taken', 'warning', 'exclamation-triangle-fill'],
        'ok' => ['Fits', 'enough seats', 'success', 'check-circle-fill'],
        'nodata' => ['No data', 'registration count not uploaded', 'secondary', 'question-circle'],
        'nocap' => ['Seats unknown', 'room has no seat capacity', 'secondary', 'question-circle'],
    ];

    /**
     * @param  array{department_id?:?int, departments?:?array, day?:?string, status?:?string, building?:?string, type?:?string}  $f
     *         departments = the departments the viewer may see (null = all)
     */
    public function build(Semester $semester, array $f = []): array
    {
        [$sittings, $reg] = $this->computed($semester);
        return $this->summarise($semester, $sittings, $reg, $f);
    }

    /** Sittings with their move plan, cached until classes, students, rooms or allocations change. */
    private function computed(Semester $semester): array
    {
        $key = 'seatcheck:'.$semester->id.':'.md5(json_encode([
            self::store()->get(self::VERSION_KEY),
            ClassSchedule::where('semester_id', $semester->id)->selectRaw('count(*) n, max(id) i, max(updated_at) u, sum(room_id) r')->first()?->toArray(),
            SectionEnrollment::where('semester_id', $semester->id)->selectRaw('count(*) n, max(id) i, max(updated_at) u, sum(students) s')->first()?->toArray(),
            Room::selectRaw('count(*) n, max(updated_at) u, sum(capacity) c, sum(is_active) a')->first()?->toArray(),
            RoomAllocation::where('semester_id', $semester->id)->selectRaw('count(*) n, max(updated_at) u, sum(department_id) d')->first()?->toArray(),
        ]));
        return self::store()->remember($key, now()->addDay(), fn () => $this->compute($semester));
    }

    /** Forget cached results (called when classes, students, rooms or allocations change). */
    public static function touch(): void
    {
        self::store()->forever(self::VERSION_KEY, uniqid('', true));
    }

    /** Results are a few MB: kept in files rather than the database cache table. */
    private static function store(): \Illuminate\Contracts\Cache\Repository
    {
        return config('cache.default') === 'array' ? Cache::store('array') : Cache::store('file');
    }

    private function compute(Semester $semester): array
    {
        $reg = [];
        $titles = [];
        foreach (SectionEnrollment::where('semester_id', $semester->id)->get() as $e) {
            $reg[$e->department_id][$e->course_code][$e->section] = $e->students;
            $titles[$e->department_id][$e->course_code] ??= $e->course_title;
        }

        $classes = ClassSchedule::with(['room', 'department'])->where('semester_id', $semester->id)->get();

        // ---- sittings
        $sittings = [];
        foreach ($classes as $c) {
            if (! $c->room) {
                continue;
            }
            $key = implode('|', [$c->room_id, $c->day, $c->start_time, $c->end_time, $c->week_pattern]);
            $m = $this->match($reg, $c);
            $m['class'] = $c;
            $m['title'] = $titles[$c->department_id][SectionEnrollment::normaliseCode($c->course_code)] ?? null;
            $sittings[$key] ??= ['key' => $key, 'room' => $c->room, 'day' => $c->day, 'start' => $c->start_time,
                'end' => $c->end_time, 'week' => $c->week_pattern, 'classes' => []];
            $sittings[$key]['classes'][] = $m;
        }

        $sittings = collect($sittings)->map(function ($s) {
            // the same section listed twice in one sitting counts once
            $seen = [];
            $students = 0;
            $known = 0;
            foreach ($s['classes'] as $i => $m) {
                $id = $m['class']->department_id.'|'.SectionEnrollment::normaliseCode($m['class']->course_code).'|'.implode(',', array_keys($m['parts']));
                if ($m['students'] !== null && isset($seen[$id])) {
                    $s['classes'][$i]['duplicate'] = true;
                    continue;
                }
                $seen[$id] = true;
                if ($m['students'] !== null) {
                    $students += $m['students'];
                    $known++;
                }
            }
            $seats = $s['room']->capacity;
            $s['students'] = $known ? $students : null;
            $s['partial'] = $known > 0 && $known < count(array_filter($s['classes'], fn ($m) => empty($m['duplicate'])));
            $s['seats'] = $seats;
            $s['fill'] = $known && $seats ? (int) round($students * 100 / $seats) : null;
            $s['excess'] = $known && $seats ? max(0, $students - $seats) : 0;
            $s['status'] = ! $known ? 'nodata' : (! $seats ? 'nocap'
                : ($students > $seats ? 'over' : ($s['fill'] >= self::NEAR ? 'near' : 'ok')));
            $s['s'] = Time::toMinutes($s['start']);
            $s['e'] = Time::toMinutes($s['end']);
            $s['plan'] = null;
            $s['alternatives'] = [];
            $s['swap'] = null;
            $s['times'] = [];
            $s['biggest'] = null;
            return $s;
        });

        $this->plan($semester, $sittings, $classes);

        return [$sittings, $reg];
    }

    /** Sittings that pass the filters (department, day, time slot, shift, building, room, type, search). */
    private function filtered(Collection $sittings, array $f): Collection
    {
        $allowed = $f['departments'] ?? null;
        $dept = $f['department_id'] ?? null;
        $slot = ! empty($f['slot']) ? TimeSlot::find($f['slot']) : null;
        $q = mb_strtolower(trim((string) ($f['q'] ?? '')));
        return $sittings->filter(function ($s) use ($allowed, $dept, $f, $slot, $q) {
            $classes = collect($s['classes'])->pluck('class');
            $ids = $classes->pluck('department_id');
            if ($allowed !== null && ! $ids->intersect($allowed)->count()) {
                return false;
            }
            if ($dept && ! $ids->contains($dept)) {
                return false;
            }
            if (! empty($f['day']) && $s['day'] !== $f['day']) {
                return false;
            }
            if ($slot && Time::overlap($s['s'], $s['e'], $slot->startMinutes(), $slot->endMinutes()) < 15) {
                return false;
            }
            if (! empty($f['shift']) && ! $classes->contains(fn ($c) => $c->department?->shift === $f['shift'])) {
                return false;
            }
            if (! empty($f['building']) && $s['room']->building !== $f['building']) {
                return false;
            }
            if (! empty($f['room_id']) && $s['room']->id !== (int) $f['room_id']) {
                return false;
            }
            if (! empty($f['type']) && $s['room']->type !== $f['type']) {
                return false;
            }
            if ($q !== '') {
                $hay = mb_strtolower($s['room']->label().' '.$classes->map(fn ($c) => $c->course_code.' '.str_replace(' ', '', $c->course_code).' '.$c->section.' '.$c->faculty.' '.$c->department?->code)->join(' ')
                    .' '.collect($s['classes'])->pluck('title')->join(' '));
                if (! str_contains($hay, $q)) {
                    return false;
                }
            }
            return true;
        });
    }

    /** Status filter, with "under" = fits but less than half the seats used. */
    private function byStatus(Collection $sittings, ?string $status): Collection
    {
        if (! $status) {
            return $sittings;
        }
        return $status === 'under'
            ? $sittings->filter(fn ($s) => $s['status'] === 'ok' && $s['fill'] < self::UNDER)
            : $sittings->where('status', $status);
    }

    private function summarise(Semester $semester, Collection $sittings, array $reg, array $f): array
    {
        $allowed = $f['departments'] ?? null;
        $visible = $this->filtered($sittings, $f);

        $counts = array_fill_keys(array_keys(self::STATUSES), 0);
        foreach ($visible as $s) {
            $counts[$s['status']]++;
        }
        $checked = $visible->whereIn('status', ['over', 'near', 'ok']);

        $rows = $this->byStatus($visible, $f['status'] ?? null)
            ->sortBy(fn ($s) => [array_search($s['status'], array_keys(self::STATUSES)), -$s['excess'], -($s['fill'] ?? 0),
                Days::order($s['day']), $s['start'], $s['room']->number])
            ->values();

        $departments = $this->byDepartment($visible, $reg, $allowed);

        return [
            'counts' => $counts,
            'under' => $checked->filter(fn ($s) => $s['status'] === 'ok' && $s['fill'] < self::UNDER)->count(),
            'sittings' => $visible->count(),
            'checked' => $checked->count(),
            'score' => $checked->count() ? (int) round(($counts['ok'] + $counts['near']) * 100 / $checked->count()) : null,
            'avg_fill' => $checked->count() ? (int) round($checked->avg('fill')) : null,
            'excess' => $visible->sum('excess'),
            'empty_seats' => $checked->where('status', '!=', 'over')->sum(fn ($s) => $s['seats'] - $s['students']),
            'students' => $visible->sum(fn ($s) => $s['students'] ?? 0),
            'rows' => $rows,
            'visible' => $visible,
            'overloaded' => $visible->where('status', 'over')->sortByDesc('excess')->values(),
            'departments' => $departments,
            'best' => $departments->filter(fn ($r) => $r['rank'] !== null)->sortBy('rank')->first(),
            'worst' => $departments->filter(fn ($r) => $r['rank'] !== null)->sortByDesc('rank')->first(),
            'rooms' => $this->byRoom($visible),
            'with_data' => array_keys($reg),
            'sections' => SectionEnrollment::where('semester_id', $semester->id)
                ->when($allowed !== null, fn ($q) => $q->whereIn('department_id', $allowed))->count(),
        ];
    }

    /** Everything the detailed analysis page shows. */
    public function report(Semester $semester, array $f = []): array
    {
        [$sittings, $reg] = $this->computed($semester);
        $data = $this->summarise($semester, $sittings, $reg, $f);
        $visible = $data['visible'];
        $checked = $visible->whereIn('status', ['over', 'near', 'ok']);

        // day x time slot: overloaded / full / checked
        $slots = TimeSlot::ordered();
        $grid = [];
        foreach ($checked as $s) {
            foreach ($slots as $slot) {
                if (Time::overlap($s['s'], $s['e'], $slot->startMinutes(), $slot->endMinutes()) >= 15) {
                    $c = &$grid[$s['day']][$slot->id];
                    $c ??= ['over' => 0, 'near' => 0, 'checked' => 0, 'excess' => 0];
                    $c['checked']++;
                    $c[$s['status']] = ($c[$s['status']] ?? 0) + 1;
                    $c['excess'] += $s['excess'];
                    unset($c);
                }
            }
        }

        // how full the rooms are, per department
        $bands = self::BANDS;
        $dist = [];
        foreach ($checked as $s) {
            $band = collect($bands)->search(fn ($b) => $s['fill'] >= $b[0] && $s['fill'] <= $b[1]);
            foreach (collect($s['classes'])->pluck('class.department')->filter()->unique('id') as $d) {
                if (($f['departments'] ?? null) !== null && ! in_array($d->id, $f['departments'], true)) {
                    continue;
                }
                $dist[$d->code] ??= array_fill_keys(array_keys($bands), 0);
                $dist[$d->code][$band]++;
                $dist['ALL'] ??= array_fill_keys(array_keys($bands), 0);
            }
            $dist['ALL'][$band]++;
        }
        ksort($dist);

        // building and room type
        $places = $checked->groupBy(fn ($s) => $s['room']->buildingLabel().'|'.$s['room']->type)->map(fn ($g, $k) => [
            'building' => explode('|', $k)[0], 'type' => explode('|', $k)[1],
            'checked' => $g->count(), 'over' => $g->where('status', 'over')->count(), 'near' => $g->where('status', 'near')->count(),
            'under' => $g->filter(fn ($s) => $s['status'] === 'ok' && $s['fill'] < self::UNDER)->count(),
            'avg_fill' => (int) round($g->avg('fill')), 'excess' => $g->sum('excess'),
            'empty' => $g->where('status', '!=', 'over')->sum(fn ($s) => $s['seats'] - $s['students']),
        ])->sortKeys()->values();

        // courses
        $courses = [];
        foreach ($checked as $s) {
            foreach ($s['classes'] as $m) {
                if ($m['students'] === null || ! empty($m['duplicate'])) {
                    continue;
                }
                $c = $m['class'];
                if (($f['departments'] ?? null) !== null && ! in_array($c->department_id, $f['departments'], true)) {
                    continue;
                }
                $k = $c->department_id.'|'.SectionEnrollment::normaliseCode($c->course_code);
                $r = &$courses[$k];
                $r ??= ['department' => $c->department, 'code' => SectionEnrollment::normaliseCode($c->course_code), 'title' => $m['title'],
                    'classes' => 0, 'over' => 0, 'near' => 0, 'worst' => 0, 'excess' => 0, 'sections' => []];
                $r['classes']++;
                if (in_array($s['status'], ['over', 'near'], true)) {
                    $r[$s['status']]++;
                }
                $r['worst'] = max($r['worst'], (int) $s['fill']);
                $r['excess'] = max($r['excess'], $s['excess']);
                $r['sections'] += $m['parts'];
                unset($r);
            }
        }
        $courses = collect($courses)->map(fn ($r) => $r + ['students' => array_sum($r['sections'])])
            ->filter(fn ($r) => $r['over'] + $r['near'] > 0)
            ->sortBy(fn ($r) => [-$r['over'], -$r['excess'], -$r['worst'], $r['code']])->values();

        // big rooms used by small classes, and overloaded classes at the same time that would fit there
        $overAt = $visible->where('status', 'over')->groupBy(fn ($s) => $s['day'].'|'.$s['week'].'|'.$s['s']);
        $underused = $checked->filter(fn ($s) => $s['status'] === 'ok' && $s['fill'] < self::UNDER && $s['seats'] >= 40)
            ->map(function ($s) use ($overAt) {
                $s['empty'] = $s['seats'] - $s['students'];
                $s['could_take'] = ($overAt[$s['day'].'|'.$s['week'].'|'.$s['s']] ?? collect())
                    ->filter(fn ($o) => $o['room']->type === $s['room']->type && $o['students'] <= $s['seats'] && $o['seats'] >= $s['students'])
                    ->values()->all();
                return $s;
            })
            ->sortBy(fn ($s) => [empty($s['could_take']), -$s['empty']])->values();

        return $data + ['grid' => $grid, 'slots' => $slots, 'dist' => $dist, 'places' => $places, 'courses' => $courses, 'underused' => $underused];
    }

    /**
     * Registered students of one class.
     * @return array{students:?int, how:string, parts:array<string,int>, note:?string}
     */
    public function match(array $reg, ClassSchedule $c): array
    {
        $out = fn (?int $n, string $how, array $parts = [], ?string $note = null) => ['students' => $n, 'how' => $how, 'parts' => $parts, 'note' => $note];
        if (! isset($reg[$c->department_id])) {
            return $out(null, 'nodept', [], 'No registration list for this department yet');
        }
        $code = SectionEnrollment::normaliseCode($c->course_code);
        $secs = $reg[$c->department_id][$code] ?? null;
        if (! $secs) {
            return $out(null, 'nocourse', [], "{$code} is not in the registration list");
        }
        $sec = strtoupper(trim((string) $c->section));
        $pick = fn (array $letters) => array_intersect_key($secs, array_flip($letters));

        $explicit = null;
        if (preg_match('/\(([A-Z][A-Z ,]*)\)\s*$/', $sec, $m)) {
            $explicit = array_values(array_filter(array_map('trim', explode(',', $m[1]))));
        } elseif (preg_match('/^\d*([A-Z])$/', $sec, $m)) {
            $explicit = [$m[1]];
        }
        if ($explicit !== null) {
            $parts = $pick($explicit);
            if (count($parts) === count($explicit)) {
                return $out(array_sum($parts), 'exact', $parts);
            }
            if (count($secs) === 1) {
                return $out(array_sum($secs), 'single', $secs, 'Only one section registered: '.array_key_first($secs));
            }
            return $out(null, 'nosection', [], 'Section '.implode(',', array_diff($explicit, array_keys($parts))).' of '.$code.' is not in the registration list');
        }
        if (preg_match('/([A-Z])$/', $sec, $m) && isset($secs[$m[1]])) {
            return $out($secs[$m[1]], 'exact', [$m[1] => $secs[$m[1]]]);
        }
        return $out(array_sum($secs), 'whole', $secs, count($secs) > 1 ? 'Whole course: all sections together' : null);
    }

    /** Move plan for overloaded sittings (greedy, biggest overload first). */
    private function plan(Semester $semester, Collection $sittings, Collection $classes): void
    {
        $busy = []; // day => [[room_id, s, e, week]]
        foreach ($classes as $c) {
            $busy[$c->day][] = [$c->room_id, Time::toMinutes($c->start_time), Time::toMinutes($c->end_time), $c->week_pattern];
        }
        // plain arrays: reading model attributes in the loops below is slow
        $rooms = Room::where('is_active', true)->whereNotNull('capacity')->get()
            ->map(fn (Room $r) => ['id' => $r->id, 'type' => $r->type, 'cap' => (int) $r->capacity, 'b' => $r->building, 'n' => $r->number, 'm' => $r])
            ->sortBy(fn ($r) => [$r['cap'], $r['n']])->values()->all();
        $own = RoomAllocation::where('semester_id', $semester->id)->whereNotNull('department_id')->get(['department_id', 'room_id'])
            ->groupBy('department_id')->map(fn ($g) => $g->pluck('room_id')->flip()->all())->all();

        $sameTime = [];
        foreach ($sittings as $k => $o) {
            $sameTime[$o['day'].'|'.$o['week'].'|'.$o['s'].'|'.$o['e']][] = $k;
        }
        $over = $sittings->where('status', 'over')->sortByDesc('excess')->keys();
        $vacated = []; // rooms left by a class the plan moves: [day, room, s, e, week, what]
        foreach ($over as $key) {
            $s = $sittings[$key];
            $here = ['id' => $s['room']->id, 'type' => $s['room']->type, 'b' => $s['room']->building];
            $ownSet = [];
            foreach ($s['classes'] as $m) {
                $ownSet += $own[$m['class']->department_id] ?? [];
            }
            // candidates in preference order: own rooms, same building, smallest
            $fit = array_values(array_filter($rooms, fn ($r) => $r['type'] === $here['type'] && $r['cap'] >= $s['students'] && $r['id'] !== $here['id']));
            usort($fit, fn ($x, $y) => [! isset($ownSet[$x['id']]), $x['b'] !== $here['b'], $x['cap'], $x['n']]
                <=> [! isset($ownSet[$y['id']]), $y['b'] !== $here['b'], $y['cap'], $y['n']]);

            $taken = $this->busyRooms($busy, $s['day'], $s['s'], $s['e'], $s['week']);
            $free = array_values(array_filter($fit, fn ($r) => ! isset($taken[$r['id']])));

            if ($free) {
                $best = $free[0];
                $after = collect($vacated)->first(fn ($v) => $v[0] === $s['day'] && $v[1] === $best['id']
                    && Time::overlap($s['s'], $s['e'], $v[2], $v[3]) > 0 && ($s['week'] === 'all' || $v[4] === 'all' || $s['week'] === $v[4]));
                $s['plan'] = ['room' => $best['m'], 'own' => isset($ownSet[$best['id']]), 'spare' => $best['cap'] - $s['students'], 'after' => $after[5] ?? null];
                $s['alternatives'] = array_map(fn ($r) => ['room' => $r['m'], 'own' => isset($ownSet[$r['id']])], array_slice($free, 1, 3));
                // the room is taken from now on; the old room becomes free
                $vacated[] = [$s['day'], $here['id'], $s['s'], $s['e'], $s['week'],
                    collect($s['classes'])->map(fn ($m) => trim($m['class']->course_code.' '.$m['class']->section))->unique()->join(', ')];
                foreach ($busy[$s['day']] as $i => $b) {
                    if ($b[0] === $here['id'] && $b[1] === $s['s'] && $b[2] === $s['e'] && $b[3] === $s['week']) {
                        unset($busy[$s['day']][$i]);
                    }
                }
                $busy[$s['day']][] = [$best['id'], $s['s'], $s['e'], $s['week']];
            } else {
                // swap with a class in a bigger room whose students fit here
                $swap = $sittings->only($sameTime[$s['day'].'|'.$s['week'].'|'.$s['s'].'|'.$s['e']] ?? [])
                    ->filter(fn ($o) => $o['key'] !== $key && $o['room']->type === $here['type']
                    && $o['seats'] >= $s['students'] && $o['students'] !== null && ! $o['partial']
                    && $o['students'] <= $s['seats'] && $o['status'] !== 'over' && empty($o['swapped']))
                    ->sortBy(fn ($o) => [$o['seats'], -$o['students']])->first();
                if ($swap) {
                    $s['swap'] = ['room' => $swap['room'], 'with' => collect($swap['classes'])->map(fn ($m) => $m['class'])->all(), 'students' => $swap['students']];
                    $tmp = $sittings[$swap['key']];
                    $tmp['swapped'] = true;
                    $sittings[$swap['key']] = $tmp;
                } else {
                    $s['times'] = $fit ? $this->otherTimes($s, $fit, $ownSet, $busy, $classes) : [];
                    $bigger = array_filter($rooms, fn ($r) => $r['type'] === $here['type'] && $r['cap'] > $s['seats'] && ! isset($taken[$r['id']]));
                    $s['biggest'] = $bigger ? end($bigger)['m'] : null;
                }
            }
            $sittings[$key] = $s;
        }
    }

    /** Rooms busy on a day between two times. */
    private function busyRooms(array $busy, string $day, int $s, int $e, string $week): array
    {
        $ids = [];
        foreach ($busy[$day] ?? [] as [$rid, $bs, $be, $bw]) {
            if (Time::overlap($s, $e, $bs, $be) > 0 && ($week === 'all' || $bw === 'all' || $week === $bw)) {
                $ids[$rid] = true;
            }
        }
        return $ids;
    }

    /**
     * Other times (a standard slot) when a big-enough room of the same kind is free and the batch and
     * the teacher have no other class: the same day first, one time per day. Evening programmes stay
     * on Friday; day programmes stay on Saturday–Thursday within working hours.
     */
    private function otherTimes(array $s, array $fit, array $ownSet, array $busy, Collection $classes): array
    {
        $evening = collect($s['classes'])->contains(fn ($m) => $m['class']->department?->shift === 'evening');
        $days = $evening ? ['FRI'] : array_values(array_diff(Days::codes(), Hours::FULL_DAYS));
        usort($days, fn ($a, $b) => [$a !== $s['day'], Days::order($a)] <=> [$b !== $s['day'], Days::order($b)]);
        $who = collect($s['classes'])->map(fn ($m) => $m['class']);
        $batches = $who->map(fn ($w) => $w->department_id.'|'.$w->section)->flip()->all();
        $teachers = $who->pluck('faculty')->filter()->flip()->all();
        if ($this->byDay === null) {
            $this->byDay = [];
            foreach ($classes as $c) {
                $this->byDay[$c->day][] = [Time::toMinutes($c->start_time), Time::toMinutes($c->end_time), $c->department_id.'|'.$c->section, (string) $c->faculty];
            }
        }
        $out = [];
        foreach ($days as $day) {
            foreach ($this->slots ??= TimeSlot::ordered() as $slot) {
                $ss = $slot->startMinutes();
                $se = $slot->endMinutes();
                if (Breaks::isBreak($day, $slot) || ! Hours::bookable($day, $slot->end_time) || ($day === $s['day'] && Time::overlap($ss, $se, $s['s'], $s['e']) > 0)) {
                    continue;
                }
                // the batch or the teacher already teaches then
                foreach ($this->byDay[$day] ?? [] as [$cs, $ce, $batch, $teacher]) {
                    if ($cs < $se && $ss < $ce && (isset($batches[$batch]) || ($teacher !== '' && isset($teachers[$teacher])))) {
                        continue 2;
                    }
                }
                $taken = $this->busyRooms($busy, $day, $ss, $se, $s['week']);
                $room = null;
                foreach ($fit as $r) {
                    if (! isset($taken[$r['id']])) {
                        $room = $r;
                        break;
                    }
                }
                if ($room) {
                    $out[] = ['day' => $day, 'slot' => $slot, 'room' => $room['m'], 'own' => isset($ownSet[$room['id']])];
                    if (count($out) >= 3) {
                        return $out;
                    }
                    break;
                }
            }
        }
        return $out;
    }

    /**
     * Per department, alphabetical, with a seat-fit score (% of its checked classes that fit,
     * full or not) and a rank by that score (fewer students without a seat breaks ties).
     */
    private function byDepartment(Collection $sittings, array $reg, ?array $allowed): Collection
    {
        $rows = [];
        foreach ($sittings as $s) {
            foreach (collect($s['classes'])->pluck('class') as $c) {
                $d = $c->department;
                if (! $d || ($allowed !== null && ! in_array($d->id, $allowed, true))) {
                    continue;
                }
                $r = &$rows[$d->id];
                $r ??= ['department' => $d, 'classes' => 0, 'over' => 0, 'near' => 0, 'ok' => 0, 'nodata' => 0, 'nocap' => 0, 'under' => 0,
                    'excess' => 0, 'seatless' => 0, 'fills' => [], 'seen' => [], 'has_data' => isset($reg[$d->id])];
                $r['classes']++;
                $r[$s['status']]++;
                if ($s['status'] === 'ok' && $s['fill'] < self::UNDER) {
                    $r['under']++;
                }
                if (! isset($r['seen'][$s['key']]) && $s['fill'] !== null) {
                    $r['seen'][$s['key']] = true;
                    $r['fills'][] = $s['fill'];
                    $r['seatless'] += $s['excess'];
                }
                if ($s['status'] === 'over') {
                    $r['excess'] = max($r['excess'], $s['excess']);
                }
                unset($r);
            }
        }
        $rows = collect($rows)->map(function ($r) {
            $checked = $r['over'] + $r['near'] + $r['ok'];
            $r['checked'] = $checked;
            $r['score'] = $checked ? (int) round(($r['ok'] + $r['near']) * 100 / $checked) : null;
            $r['over_rate'] = $checked ? (int) round($r['over'] * 100 / $checked) : null;
            $r['avg_fill'] = $r['fills'] ? (int) round(array_sum($r['fills']) / count($r['fills'])) : null;
            $r['grade'] = self::grade($r['score']);
            unset($r['fills'], $r['seen']);
            return $r;
        });
        // only departments with their own registration list are ranked
        $ranks = $rows->filter(fn ($r) => $r['score'] !== null && $r['has_data'])
            ->sortBy(fn ($r) => [-$r['score'], $r['seatless'], $r['department']->code])
            ->keys()->values()->flip()->map(fn ($i) => $i + 1);
        return $rows->map(fn ($r, $k) => $r + ['rank' => $ranks[$k] ?? null])
            ->sortBy(fn ($r) => $r['department']->code)->values();
    }

    /** A–D grade for a seat-fit score. */
    public static function grade(?int $score): ?array
    {
        return match (true) {
            $score === null => null,
            $score >= 90 => ['A', 'Excellent', 'success'],
            $score >= 75 => ['B', 'Good', 'primary'],
            $score >= 60 => ['C', 'Needs work', 'warning'],
            default => ['D', 'Poor', 'danger'],
        };
    }

    private function byRoom(Collection $sittings): Collection
    {
        return $sittings->groupBy(fn ($s) => $s['room']->id)->map(function ($g) {
            $checked = $g->whereIn('status', ['over', 'near', 'ok']);
            return [
                'room' => $g->first()['room'],
                'sittings' => $g->count(),
                'over' => $g->where('status', 'over')->count(),
                'near' => $g->where('status', 'near')->count(),
                'ok' => $g->where('status', 'ok')->count(),
                'max_students' => $checked->max('students'),
                'max_fill' => $checked->max('fill'),
                'avg_fill' => $checked->count() ? (int) round($checked->avg('fill')) : null,
            ];
        })->sortBy(fn ($r) => [-$r['over'], -$r['near'], -($r['max_fill'] ?? -1), $r['room']->number])->values();
    }
}
