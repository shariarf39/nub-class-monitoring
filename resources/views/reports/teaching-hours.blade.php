@extends('layouts.app')
@section('title', 'Teaching hours')
@section('content')
@php
    use App\Services\TeachingHoursService as TH;
    use App\Support\Days;
    use App\Support\Time;
    $hm = fn ($h) => TH::hm((float) $h);
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
    $link = fn (array $over) => route('reports.hours', array_filter(array_merge(request()->except('page'), $over), fn ($v) => $v !== null && $v !== ''));
    $weeks = $data['weeks'] ?? $defaultWeeks;
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
        <div class="eyebrow mb-1">{{ $semester?->name ?? 'No semester' }} · from the routine</div>
        <h3 class="page-title"><i class="bi bi-hourglass-split text-primary"></i> Teaching hours</h3>
        <div class="page-sub">How many hours each department teaches: theory and lab, per week and for the semester, by course, day, time and room.</div>
    </div>
    <div class="d-flex gap-2 d-print-none">
        <a href="{{ route('reports.hours.export', request()->query()) }}" class="btn btn-outline-success btn-sm"><i class="bi bi-file-earmark-excel me-1"></i>Export Excel</a>
        <button onclick="window.print()" class="btn btn-light btn-sm"><i class="bi bi-printer me-1"></i>Print</button>
    </div>
</div>

<form method="GET" class="card filter-bar mb-3 d-print-none"><div class="card-body">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-4 col-xl-3"><label class="form-label small mb-0">Search</label>
            <input type="search" name="q" value="{{ $f['q'] ?? '' }}" class="form-control form-control-sm" placeholder="Course, section, teacher…"></div>
        <div class="col-6 col-md-4 col-xl-2"><label class="form-label small mb-0">Department</label>
            <select name="department_id" class="form-select form-select-sm">
                @if($departments->count() > 1)<option value="">All departments</option>@endif
                @foreach($departments as $d)<option value="{{ $d->id }}" @selected(($f['department_id'] ?? null) == $d->id)>{{ $d->code }}</option>@endforeach
            </select></div>
        <div class="col-6 col-md-4 col-xl-2"><label class="form-label small mb-0">Programme</label>
            <select name="shift" class="form-select form-select-sm"><option value="">Day & evening</option>
                <option value="day" @selected(($f['shift'] ?? null) === 'day')>Day programmes</option>
                <option value="evening" @selected(($f['shift'] ?? null) === 'evening')>Evening programmes</option></select></div>
        <div class="col-6 col-md-3 col-xl-2"><label class="form-label small mb-0">Class type</label>
            <select name="class_type" class="form-select form-select-sm"><option value="">Theory & lab</option>
                <option value="theory" @selected(($f['class_type'] ?? null) === 'theory')>Theory only</option>
                <option value="lab" @selected(($f['class_type'] ?? null) === 'lab')>Lab only</option></select></div>
        <div class="col-6 col-md-3 col-xl-2"><label class="form-label small mb-0">Day</label>
            <select name="day" class="form-select form-select-sm"><option value="">All days</option>
                @foreach(Days::codes() as $d)<option value="{{ $d }}" @selected(($f['day'] ?? null) === $d)>{{ Days::name($d) }}</option>@endforeach</select></div>
        <div class="col-6 col-md-3 col-xl-2"><label class="form-label small mb-0">Building</label>
            <select name="building" class="form-select form-select-sm"><option value="">All buildings</option>
                @foreach(['MB' => 'Main (MB)', 'TB' => 'Textile (TB)', 'BASEMENT' => 'Basement'] as $k => $v)<option value="{{ $k }}" @selected(($f['building'] ?? null) === $k)>{{ $v }}</option>@endforeach</select></div>
        <div class="col-6 col-md-3 col-xl-2"><label class="form-label small mb-0">Room type</label>
            <select name="type" class="form-select form-select-sm"><option value="">Classrooms & labs</option>
                <option value="classroom" @selected(($f['type'] ?? null) === 'classroom')>Classrooms</option>
                <option value="lab" @selected(($f['type'] ?? null) === 'lab')>Lab rooms</option></select></div>
        <div class="col-6 col-md-3 col-xl-2"><label class="form-label small mb-0">Teaching weeks</label>
            <input type="number" name="weeks" min="1" max="30" value="{{ $f['weeks'] ?? '' }}" placeholder="{{ $defaultWeeks }}" class="form-control form-control-sm"
                   title="Weeks in the semester, for semester hours. Empty = from the semester dates ({{ $defaultWeeks }})"></div>
        <div class="col-md-auto d-flex gap-1">
            <button class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1"></i>Apply</button>
            <a href="{{ route('reports.hours') }}" class="btn btn-light btn-sm" title="Clear"><i class="bi bi-x-lg"></i></a>
        </div>
    </div>
</div></form>

@if(! $data || ! $data['total'])
    <div class="alert alert-info">No classes match these filters.</div>
@else
@php
    $t = $data['total'];
    $deps = $data['departments'];
    $maxH = max(0.01, $deps->max('hours'));
@endphp

<div class="alert alert-light border small d-flex gap-2 mb-3"><i class="bi bi-info-circle text-primary"></i>
    <div>Hours per week as in the routine. A lab held only in odd or even weeks counts half its length. Every section's class counts; when sections sit together in one room the room hour is counted once in <em>room hours</em>. Semester = weekly hours × {{ $weeks }} teaching weeks{{ empty($f['weeks']) ? ' ('.$semester->start_date->format('j M').' – '.$semester->end_date->format('j M Y').')' : '' }}.</div>
</div>

{{-- ---------------------------------------------------------------- headline --}}
<div class="row g-3 mb-4">
    <div class="col-6 col-xl">
        <div class="kpi"><span class="kpi-icon"><i class="bi bi-clock"></i></span>
            <div class="label">Class hours / week</div><div class="value">{{ $hm($t['hours']) }}</div>
            <div class="hint">{{ $n($t['classes']) }} classes · room hours {{ $hm($t['room_hours']) }}</div></div>
    </div>
    <div class="col-6 col-xl">
        <div class="kpi"><span class="kpi-icon green"><i class="bi bi-journal-text"></i></span>
            <div class="label">Theory / week</div><div class="value">{{ $hm($t['theory']) }}</div>
            <div class="hint">{{ 100 - $t['lab_share'] }}% · {{ $n($t['theory_classes']) }} classes · {{ $t['theory_courses'] }} courses</div></div>
    </div>
    <div class="col-6 col-xl">
        <div class="kpi"><span class="kpi-icon violet"><i class="bi bi-pc-display"></i></span>
            <div class="label">Lab / week</div><div class="value">{{ $hm($t['lab']) }}</div>
            <div class="hint">{{ $t['lab_share'] }}% · {{ $n($t['lab_classes']) }} classes · {{ $t['lab_courses'] }} courses</div></div>
    </div>
    <div class="col-6 col-xl">
        <div class="kpi"><span class="kpi-icon amber"><i class="bi bi-calendar-range"></i></span>
            <div class="label">Semester ({{ $weeks }} weeks)</div><div class="value">{{ number_format($t['semester']) }} h</div>
            <div class="hint">theory {{ number_format($t['semester_theory']) }} h · lab {{ number_format($t['semester_lab']) }} h</div></div>
    </div>
    <div class="col-12 col-xl">
        <div class="kpi"><span class="kpi-icon rose"><i class="bi bi-collection"></i></span>
            <div class="label">Courses · sections</div><div class="value">{{ $t['courses'] }} · {{ $t['sections'] }}</div>
            <div class="hint">{{ $hm($t['per_course']) }} a week per course · {{ $t['rooms'] }} rooms</div></div>
    </div>
</div>

@if($deps->count() > 1)
@php
    $most = $deps->sortByDesc('hours')->first();
    $labTop = $deps->sortByDesc('lab_share')->first();
    $longest = $deps->filter(fn ($r) => $r['avg_theory'])->sortByDesc('avg_theory')->first();
    $evening = $deps->sortByDesc('evening')->first();
@endphp
<div class="row g-3 mb-4">
    @foreach(array_filter([
        ['trophy', 'Most teaching', $most, $hm($most['hours']).' a week ('.round($most['hours'] * 100 / max(0.01, $t['hours'])).'% of all)'],
        $labTop['lab'] > 0 ? ['pc-display', 'Highest lab share', $labTop, $labTop['lab_share'].'% lab · '.$hm($labTop['lab']).' a week'] : null,
        $longest ? ['stopwatch', 'Longest theory class', $longest, $longest['avg_theory'].' minutes on average'] : null,
        $evening['evening'] > 0 ? ['moon-stars', 'Most evening hours', $evening, $hm($evening['evening']).' a week after 5:20 PM'] : null,
    ]) as [$icon, $label, $r, $text])
        <div class="col-6 col-xl-3">
            <div class="hrs-insight"><i class="bi bi-{{ $icon }}"></i>
                <div><div class="small text-muted">{{ $label }}</div><div><strong>{{ $r['department']->code }}</strong> · {{ $text }}</div></div></div>
        </div>
    @endforeach
</div>
@endif

{{-- ---------------------------------------------------------------- departments --}}
<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between gap-2"><span><i class="bi bi-building me-1 text-primary"></i> Department-wise teaching hours</span>
        <span class="small text-muted fw-normal d-flex gap-3 align-items-center"><span><i class="hrs-key theory"></i>Theory</span><span><i class="hrs-key lab"></i>Lab</span><span># = rank by hours</span></span></div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 hrs-table">
            <thead class="table-light"><tr>
                <th>#</th><th>Department</th><th class="text-end">Classes /wk</th><th style="min-width:200px">Hours / week</th>
                <th class="text-end">Theory</th><th class="text-end">Lab</th><th class="text-end">Lab %</th><th class="text-end">Semester</th>
                <th class="text-end" title="Theory courses / lab courses">Courses</th><th class="text-end">Sections</th><th class="text-end" title="Hours a week per course">Per course</th>
                <th class="text-end" title="How long one class is (the most common length in the routine)">Per class</th><th>Busiest day</th><th class="text-end" title="Hours a week starting after 5:20 PM">Evening</th><th class="text-end">Rooms</th>
            </tr></thead>
            <tbody>
            @foreach($deps as $r)
                <tr>
                    <td class="text-muted small">{{ $r['rank'] }}</td>
                    <td><a href="{{ $link(['department_id' => $r['department']->id]) }}" class="fw-semibold text-decoration-none"><span class="dept-dot" style="background:{{ $r['department']->color }}"></span>{{ $r['department']->code }}</a>
                        <div class="small text-muted text-truncate" style="max-width:190px">{{ $r['department']->name }}</div></td>
                    <td class="text-end">{{ $n($r['classes']) }}</td>
                    <td><div class="d-flex align-items-center gap-2">
                        <div class="hrs-bar" title="Theory {{ $hm($r['theory']) }} · Lab {{ $hm($r['lab']) }}">
                            <span class="theory" style="width:{{ $r['theory'] * 100 / $maxH }}%"></span><span class="lab" style="width:{{ $r['lab'] * 100 / $maxH }}%"></span></div>
                        <strong class="text-nowrap">{{ $hm($r['hours']) }}</strong></div></td>
                    <td class="text-end text-nowrap">{{ $hm($r['theory']) }}</td>
                    <td class="text-end text-nowrap">{{ $r['lab'] ? $hm($r['lab']) : '—' }}</td>
                    <td class="text-end">{{ $r['lab_share'] }}%</td>
                    <td class="text-end text-nowrap">{{ number_format($r['semester']) }} h</td>
                    <td class="text-end">{{ $r['theory_courses'] }} / {{ $r['lab_courses'] }}</td>
                    <td class="text-end">{{ $r['sections'] }}</td>
                    <td class="text-end text-nowrap">{{ $hm($r['per_course']) }}</td>
                    <td class="text-end text-nowrap small">@if($r['theory_len'])Theory <strong>{{ $hm($r['theory_len'] / 60) }}</strong>@endif @if($r['lab_len'])<br>Lab <strong>{{ $hm($r['lab_len'] / 60) }}</strong>@endif</td>
                    <td class="text-nowrap">{{ $r['busiest'] ? Days::short($r['busiest']).' · '.$hm($r['busiest_hours']) : '—' }}</td>
                    <td class="text-end text-nowrap">{{ $r['evening'] ? $hm($r['evening']) : '—' }}</td>
                    <td class="text-end">{{ $r['rooms'] }}</td>
                </tr>
            @endforeach
            </tbody>
            @if($deps->count() > 1)
            <tfoot class="table-light fw-semibold"><tr>
                <td></td><td>All</td><td class="text-end">{{ $n($t['classes']) }}</td><td>{{ $hm($t['hours']) }}</td><td class="text-end">{{ $hm($t['theory']) }}</td><td class="text-end">{{ $hm($t['lab']) }}</td>
                <td class="text-end">{{ $t['lab_share'] }}%</td><td class="text-end">{{ number_format($t['semester']) }} h</td><td class="text-end">{{ $t['theory_courses'] }} / {{ $t['lab_courses'] }}</td>
                <td class="text-end">{{ $t['sections'] }}</td><td class="text-end">{{ $hm($t['per_course']) }}</td><td class="text-end small text-nowrap">@if($t['theory_len'])Theory {{ $hm($t['theory_len'] / 60) }}@endif @if($t['lab_len'])<br>Lab {{ $hm($t['lab_len'] / 60) }}@endif</td>
                <td>{{ $t['busiest'] ? Days::short($t['busiest']).' · '.$hm($t['busiest_hours']) : '' }}</td><td class="text-end">{{ $hm($t['evening']) }}</td><td class="text-end">{{ $t['rooms'] }}</td>
            </tr></tfoot>
            @endif
        </table>
    </div>
</div>

{{-- ---------------------------------------------------------------- per class --}}
<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between gap-2"><span><i class="bi bi-stopwatch me-1 text-primary"></i> Per class: how long one theory class and one lab is</span>
        <span class="small text-muted fw-normal">From the start and end times in the routine. "× n" = classes a week of that length</span></div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>Department</th>
                <th class="text-end">Per theory class</th><th>All theory lengths</th><th class="text-end">Theory /wk</th>
                <th class="text-end">Per lab</th><th>All lab lengths</th><th class="text-end">Lab /wk</th></tr></thead>
            <tbody>
            @foreach($deps as $r)
                <tr>
                    <td class="text-nowrap"><span class="dept-dot" style="background:{{ $r['department']->color }}"></span><strong>{{ $r['department']->code }}</strong></td>
                    <td class="text-end">@if($r['theory_len'])<span class="hrs-len theory">{{ $hm($r['theory_len'] / 60) }}</span>@else<span class="text-muted">—</span>@endif</td>
                    <td class="small">{{ collect($r['theory_lens'])->map(fn ($n2, $m) => $hm($m / 60).' × '.$n2)->join(' · ') ?: '—' }}</td>
                    <td class="text-end text-nowrap">{{ $r['theory'] ? $hm($r['theory']) : '—' }}</td>
                    <td class="text-end">@if($r['lab_len'])<span class="hrs-len lab">{{ $hm($r['lab_len'] / 60) }}</span>@else<span class="text-muted">—</span>@endif</td>
                    <td class="small">{{ collect($r['lab_lens'])->map(fn ($n2, $m) => $hm($m / 60).' × '.$n2)->join(' · ') ?: '—' }}</td>
                    <td class="text-end text-nowrap">{{ $r['lab'] ? $hm($r['lab']) : '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="card-footer small text-muted">A lab held only in odd or even weeks is counted as half a class a week. Each course's own times are in the course table below.</div>
</div>

<div class="row g-3 mb-4">
    {{-- ---------------------------------------------------------------- by day --}}
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between"><span><i class="bi bi-calendar-week me-1 text-primary"></i> Hours by day</span>
                <span class="small text-muted fw-normal">darker = more hours in that department's week</span></div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0 text-center">
                    <thead class="table-light"><tr><th class="text-start">Department</th>@foreach(Days::codes() as $d)<th>{{ Days::short($d) }}</th>@endforeach<th>Total</th></tr></thead>
                    <tbody>
                    @foreach($data['byDay'] as $code => $days)
                        @php $max = max(0.01, max($days)); @endphp
                        <tr class="{{ $code === 'ALL' ? 'fw-semibold table-light' : '' }}">
                            <th class="text-start">{{ $code === 'ALL' ? 'All' : $code }}</th>
                            @foreach(Days::codes() as $d)
                                @php $h = $days[$d] ?? 0; $a = $h ? 0.08 + 0.55 * $h / $max : 0; @endphp
                                <td class="small text-nowrap" style="{{ $h ? 'background: rgba(37, 99, 235, '.round($a, 2).');'.($a > .45 ? 'color:#fff;' : '') : '' }}">{{ $h ? $n($h) : '—' }}</td>
                            @endforeach
                            <td class="small fw-semibold text-nowrap">{{ $n(array_sum($days)) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-footer small text-muted">Hours per week</div>
        </div>
    </div>
    {{-- ---------------------------------------------------------------- by slot --}}
    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-clock-history me-1 text-primary"></i> Hours by time of day</div>
            <div class="card-body">
                @php $slotMax = max(0.01, collect($data['bySlot'])->map(fn ($x) => ($x['theory'] ?? 0) + ($x['lab'] ?? 0))->max()); @endphp
                @foreach($data['slots'] as $sl)
                    @php $x = $data['bySlot'][$sl->id] ?? []; $th = $x['theory'] ?? 0; $lb = $x['lab'] ?? 0; @endphp
                    <div class="hrs-slot">
                        <div class="hrs-slot-name">{{ $sl->label }}<div class="small text-muted">{{ Time::range($sl->start_time, $sl->end_time) }}</div></div>
                        <div class="hrs-bar flex-grow-1" title="Theory {{ $hm($th) }} · Lab {{ $hm($lb) }}">
                            <span class="theory" style="width:{{ $th * 100 / $slotMax }}%"></span><span class="lab" style="width:{{ $lb * 100 / $slotMax }}%"></span></div>
                        <div class="hrs-slot-val">{{ $hm($th + $lb) }}</div>
                    </div>
                @endforeach
                <div class="small text-muted mt-2"><i class="hrs-key theory"></i>Theory <i class="hrs-key lab ms-2"></i>Lab · the part of each class inside the slot</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    {{-- ---------------------------------------------------------------- lengths --}}
    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-stopwatch me-1 text-primary"></i> How long the classes are</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th>Length</th><th class="text-end">Theory</th><th class="text-end">Lab</th><th style="min-width:140px">Classes a week</th></tr></thead>
                    <tbody>
                    @php $lenMax = max(0.01, collect($data['lengths'])->map(fn ($x) => $x['theory'] + $x['lab'])->max()); @endphp
                    @foreach($data['lengths'] as $len => $x)
                        <tr><td class="text-nowrap">{{ $len }} min <span class="text-muted small">({{ $hm($len / 60) }})</span></td>
                            <td class="text-end">{{ $n($x['theory']) }}</td><td class="text-end">{{ $n($x['lab']) }}</td>
                            <td><div class="hrs-bar"><span class="theory" style="width:{{ $x['theory'] * 100 / $lenMax }}%"></span><span class="lab" style="width:{{ $x['lab'] * 100 / $lenMax }}%"></span></div></td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    {{-- ---------------------------------------------------------------- places --}}
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-buildings me-1 text-primary"></i> Where the hours are taught</div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light"><tr><th>Building</th><th>Room type</th><th class="text-end">Rooms</th><th class="text-end">Classes /wk</th><th class="text-end">Theory</th><th class="text-end">Lab</th><th class="text-end">Total /wk</th><th class="text-end">Per room</th></tr></thead>
                    <tbody>
                    @foreach($data['places'] as $p)
                        <tr><td>{{ $p['building'] }}</td><td>{{ $p['type'] === 'lab' ? 'Lab rooms' : 'Classrooms' }}</td><td class="text-end">{{ $p['rooms'] }}</td>
                            <td class="text-end">{{ $n($p['classes']) }}</td><td class="text-end text-nowrap">{{ $p['theory'] ? $hm($p['theory']) : '—' }}</td><td class="text-end text-nowrap">{{ $p['lab'] ? $hm($p['lab']) : '—' }}</td>
                            <td class="text-end fw-semibold text-nowrap">{{ $hm($p['hours']) }}</td><td class="text-end text-nowrap">{{ $hm($p['hours'] / max(1, $p['rooms'])) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-footer small text-muted">Lab classes held in classrooms count as lab hours; theory in lab rooms as theory.</div>
        </div>
    </div>
</div>

{{-- ---------------------------------------------------------------- courses --}}
<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between gap-2">
        <span><i class="bi bi-journal-bookmark me-1 text-primary"></i> Course-wise hours <span class="text-muted fw-normal small">· {{ $data['courses']->count() }} courses</span></span>
        <span class="small text-muted fw-normal">Hours a week for all sections together; "per section" = what one section gets</span>
    </div>
    <div class="table-responsive hrs-courses">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>Dept</th><th>Course</th><th>Kind</th><th class="text-end">Sections</th><th class="text-end">Classes /wk</th>
                <th class="text-end">Theory</th><th class="text-end">Lab</th><th class="text-end">Total /wk</th><th class="text-end">Per section</th><th class="text-end">Semester</th><th style="min-width:260px">Per class (time in the routine)</th><th>Days</th></tr></thead>
            <tbody>
            @foreach($data['courses'] as $c)
                <tr>
                    <td class="text-nowrap"><span class="dept-dot" style="background:{{ $c['department']->color }}"></span>{{ $c['department']->code }}</td>
                    <td><strong class="text-nowrap">{{ $c['code'] }}</strong>@if($c['title'])<div class="small text-muted">{{ $c['title'] }}</div>@endif</td>
                    <td><span class="badge {{ $c['kind'] === 'Lab' ? 'text-bg-light border text-primary' : ($c['kind'] === 'Theory' ? 'text-bg-light border' : 'text-bg-light border text-success') }}">{{ $c['kind'] }}</span></td>
                    <td class="text-end" title="{{ $c['sections']->join(', ') }}">{{ $c['sections']->count() }}</td>
                    <td class="text-end">{{ $n($c['classes']) }}</td>
                    <td class="text-end text-nowrap">{{ $c['theory'] ? $hm($c['theory']) : '—' }}</td>
                    <td class="text-end text-nowrap">{{ $c['lab'] ? $hm($c['lab']) : '—' }}</td>
                    <td class="text-end fw-semibold text-nowrap">{{ $hm($c['hours']) }}</td>
                    <td class="text-end text-nowrap">{{ $hm($c['per_section']) }}</td>
                    <td class="text-end text-nowrap">{{ number_format($c['hours'] * $weeks) }} h</td>
                    <td class="small">
                        @foreach($c['kinds'] as $kind => $k)
                            <div class="hrs-per {{ $kind }}">
                                <span class="hrs-len {{ $kind }}">{{ $kind === 'lab' ? 'Lab' : 'Theory' }} {{ $hm($k['length'] / 60) }}</span>
                                per class{{ count($k['lengths']) > 1 ? ' (also '.collect($k['lengths'])->reject(fn ($m) => $m === $k['length'])->map(fn ($m) => $hm($m / 60))->join(', ').')' : '' }}
                                · {{ $n($k['per_section']) }} a week per section = <strong>{{ $hm($k['hours_per_section']) }}</strong>{{ $k['alternate'] ? ' (alternate weeks count ½)' : '' }}
                                <div class="text-muted">{{ implode(', ', array_slice($k['times'], 0, 4)) }}{{ count($k['times']) > 4 ? ' +'.(count($k['times']) - 4).' more' : '' }}</div>
                            </div>
                        @endforeach
                    </td>
                    <td class="small text-nowrap">{{ $c['days']->join(' ') }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection
