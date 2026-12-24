@extends('layouts.app')
@section('title', 'Seat check · detailed analysis')
@section('content')
@php
    use App\Services\SeatCheckService;
    use App\Support\Days;
    use App\Support\Time;
    $bandColors = ['lt25' => '#cbd5e1', 'lt50' => '#bbf7d0', 'lt75' => '#4ade80', 'lt90' => '#16a34a', 'full' => '#f59e0b', 'over25' => '#f87171', 'over50' => '#b91c1c'];
    $classNames = fn ($s) => collect($s['classes'])->map(fn ($m) => trim($m['class']->course_code.' '.$m['class']->section).' ('.$m['class']->department?->code.')')->unique()->join(', ');
    $link = fn (array $over) => route('seats.index', array_filter(array_merge(request()->only(['department_id', 'day', 'slot', 'shift', 'building', 'room_id', 'type', 'q']), $over), fn ($v) => $v !== null && $v !== ''));
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
        <div class="eyebrow mb-1">{{ $semester?->name ?? 'No semester' }} · Seat check</div>
        <h3 class="page-title"><i class="bi bi-bar-chart-line text-primary"></i> Detailed analysis</h3>
        <div class="page-sub">How well each program's classes fit their rooms: scores and ranking, crowded days and times, how full rooms are, buildings, courses, and big rooms left half empty.</div>
    </div>
    <div class="d-flex gap-2 d-print-none">
        <a href="{{ $link([]) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-clipboard2-pulse me-1"></i>Room fit &amp; move plan</a>
        <button onclick="window.print()" class="btn btn-light btn-sm"><i class="bi bi-printer me-1"></i>Print</button>
    </div>
</div>

@if(! $data)
    <div class="alert alert-warning">No semester yet.</div>
@else
@include('seats._filters', ['route' => 'seats.report'])

@if(! $data['checked'])
    <div class="alert alert-info"><i class="bi bi-info-circle me-1"></i> Nothing could be checked with these filters: no registered-student counts for these classes yet.</div>
@else
@php $g = SeatCheckService::grade($data['score']); @endphp

{{-- ---------------------------------------------------------------- headline --}}
<div class="row g-3 mb-4">
    <div class="col-6 col-xl">
        <div class="kpi"><span class="kpi-icon {{ ['success' => 'green', 'primary' => '', 'warning' => 'amber', 'danger' => 'rose'][$g[2]] }}"><i class="bi bi-speedometer"></i></span>
            <div class="label">Seat-fit score</div><div class="value">{{ $data['score'] }}% <span class="badge text-bg-{{ $g[2] }} fs-6 align-middle">{{ $g[0] }}</span></div>
            <div class="hint">{{ $g[1] }}: room-times with a seat for everyone</div></div>
    </div>
    <div class="col-6 col-xl">
        <div class="kpi"><span class="kpi-icon"><i class="bi bi-list-check"></i></span>
            <div class="label">Checked</div><div class="value">{{ number_format($data['checked']) }}</div>
            <div class="hint">room-times with a count · {{ number_format($data['counts']['nodata'] + $data['counts']['nocap']) }} without</div></div>
    </div>
    <div class="col-6 col-xl">
        <div class="kpi"><span class="kpi-icon rose"><i class="bi bi-exclamation-octagon"></i></span>
            <div class="label">Without a seat</div><div class="value text-danger">{{ number_format($data['excess']) }}</div>
            <div class="hint">students, in {{ $data['counts']['over'] }} overloaded room-times</div></div>
    </div>
    <div class="col-6 col-xl">
        <div class="kpi"><span class="kpi-icon violet"><i class="bi bi-percent"></i></span>
            <div class="label">Average fill</div><div class="value">{{ $data['avg_fill'] }}%</div>
            <div class="hint">of the seats while a class is on</div></div>
    </div>
    <div class="col-12 col-xl">
        <div class="kpi"><span class="kpi-icon green"><i class="bi bi-box-arrow-in-down"></i></span>
            <div class="label">Empty seats</div><div class="value">{{ number_format($data['empty_seats']) }}</div>
            <div class="hint">in rooms that fit · {{ $data['under'] }} under {{ SeatCheckService::UNDER }}% filled</div></div>
    </div>
</div>

{{-- ---------------------------------------------------------------- programs --}}
@php
    $ranked = $data['departments']->filter(fn ($r) => $r['rank'] !== null)->sortBy('rank')->values();
@endphp
<div class="row g-3 mb-4">
    <div class="col-xl-8">
        <div class="card h-100">
            <div class="card-header d-flex flex-wrap justify-content-between gap-2"><span><i class="bi bi-building me-1 text-primary"></i> Academic Program scorecard</span>
                <span class="small text-muted fw-normal">Score = % of the program's checked classes with a seat for everyone. A ≥ 90 · B 75–89 · C 60–74 · D under 60</span></div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light"><tr>
                        <th>#</th><th>Academic Program</th><th style="min-width:150px">Score</th><th class="text-end">Checked</th>
                        <th class="text-end text-danger">Over</th><th class="text-end text-warning-emphasis">Full</th><th class="text-end text-success">Fits</th>
                        <th class="text-end" title="Fits, but under {{ SeatCheckService::UNDER }}% of the seats used">Underused</th><th class="text-end">Avg fill</th><th class="text-end" title="Students without a seat, all overloaded room-times">No seat</th><th class="text-end" title="The worst single overload">Worst</th>
                    </tr></thead>
                    <tbody>
                    @foreach($data['departments']->filter(fn ($r) => $r['has_data'] && $r['checked'] > 0) as $r)
                        <tr>
                            <td class="text-muted small">{{ $r['rank'] }}</td>
                            <td><a href="{{ route('seats.report', array_merge(request()->except('department_id'), ['department_id' => $r['department']->id])) }}" class="fw-semibold text-decoration-none">
                                <span class="dept-dot" style="background:{{ $r['department']->color }}"></span>{{ $r['department']->code }}</a>
                                <div class="small text-muted text-truncate" style="max-width:180px">{{ $r['department']->name }}</div></td>
                            <td><div class="d-flex align-items-center gap-2">
                                <span class="badge text-bg-{{ $r['grade'][2] }}" title="{{ $r['grade'][1] }}">{{ $r['grade'][0] }}</span>
                                <div class="fit-bar flex-grow-1" style="width:auto"><span class="fit-{{ $r['score'] >= 75 ? 'ok' : ($r['score'] >= 60 ? 'near' : 'over') }}" style="width:{{ $r['score'] }}%"></span></div>
                                <span class="small fw-semibold">{{ $r['score'] }}%</span></div></td>
                            <td class="text-end">{{ $r['checked'] }}</td>
                            <td class="text-end fw-semibold {{ $r['over'] ? 'text-danger' : 'text-muted' }}">{{ $r['over'] }} <span class="small fw-normal text-muted">({{ $r['over_rate'] }}%)</span></td>
                            <td class="text-end {{ $r['near'] ? 'text-warning-emphasis' : 'text-muted' }}">{{ $r['near'] }}</td>
                            <td class="text-end {{ $r['ok'] ? 'text-success' : 'text-muted' }}">{{ $r['ok'] }}</td>
                            <td class="text-end">{{ $r['under'] }}</td>
                            <td class="text-end">{{ $r['avg_fill'] }}%</td>
                            <td class="text-end {{ $r['seatless'] ? 'text-danger fw-semibold' : 'text-muted' }}">{{ $r['seatless'] }}</td>
                            <td class="text-end">{{ $r['excess'] ? '+'.$r['excess'] : '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @php $missing = $data['departments']->reject(fn ($r) => $r['has_data']); @endphp
            @if($missing->isNotEmpty())
                <div class="card-footer small text-muted"><i class="bi bi-hourglass-split me-1"></i>No list yet (not ranked): {{ $missing->map(fn ($r) => $r['department']->code)->join(', ') }}</div>
            @endif
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-trophy me-1 text-warning"></i> Ranking</div>
            <div class="card-body">
                @forelse($ranked as $r)
                    <div class="fit-rank {{ $loop->first ? 'best' : ($loop->last && $ranked->count() > 1 ? 'worst' : '') }}">
                        <span class="fit-rank-no">{{ $r['rank'] }}</span>
                        <div class="flex-grow-1">
                            <div class="d-flex justify-content-between"><strong>{{ $r['department']->code }}</strong><span class="badge text-bg-{{ $r['grade'][2] }}">{{ $r['grade'][0] }} · {{ $r['score'] }}%</span></div>
                            <div class="small text-muted">
                                @if($loop->first && $ranked->count() > 1) Best fit: fewest overloaded classes.
                                @elseif($loop->last && $ranked->count() > 1) Needs attention: {{ $r['over'] }} overloaded classes, {{ $r['seatless'] }} students without a seat.
                                @else {{ $r['over'] }} overloaded · {{ $r['near'] }} full · avg {{ $r['avg_fill'] }}% filled
                                @endif
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="text-muted small">No program has a registration list yet.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>

{{-- ---------------------------------------------------------------- day x slot --}}
<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between gap-2"><span><i class="bi bi-grid-3x3 me-1 text-primary"></i> When rooms are overloaded</span>
        <span class="small text-muted fw-normal">Each cell: overloaded / checked room-times in that slot. Darker red = a bigger share overloaded. Click a cell to see the classes.</span></div>
    <div class="table-responsive">
        <table class="table table-sm table-bordered align-middle mb-0 text-center fit-grid">
            <thead class="table-light"><tr><th class="text-start">Day</th>
                @foreach($data['slots'] as $sl)<th class="small">{{ $sl->label }}<div class="fw-normal text-muted">{{ $sl->range() }}</div></th>@endforeach
                <th>Day total</th></tr></thead>
            <tbody>
            @foreach(Days::codes() as $day)
                @php $row = $data['grid'][$day] ?? []; $dayOver = collect($row)->sum('over'); $dayChecked = collect($row)->sum('checked'); @endphp
                <tr>
                    <th class="text-start">{{ Days::name($day) }}</th>
                    @foreach($data['slots'] as $sl)
                        @php $c = $row[$sl->id] ?? null; $share = $c && $c['checked'] ? $c['over'] / $c['checked'] : 0; @endphp
                        @if(! $c)
                            <td class="text-muted small">—</td>
                        @else
                            <td style="background: {{ $c['over'] ? 'rgba(220, 38, 38, '.round(0.12 + 0.75 * $share, 2).')' : '#f0fdf4' }}; color: {{ $share > .45 ? '#fff' : 'inherit' }}">
                                <a href="{{ $link(['day' => $day, 'slot' => $sl->id, 'status' => 'over']) }}#all-classes" class="text-reset text-decoration-none d-block"
                                   title="{{ $c['over'] }} overloaded, {{ $c['near'] ?? 0 }} full of {{ $c['checked'] }} checked · {{ $c['excess'] }} students without a seat">
                                    <strong>{{ $c['over'] }}</strong><span class="small opacity-75">/{{ $c['checked'] }}</span></a>
                            </td>
                        @endif
                    @endforeach
                    <td class="fw-semibold {{ $dayOver ? 'text-danger' : 'text-muted' }}">{{ $dayOver }}<span class="small text-muted fw-normal">/{{ $dayChecked }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>

{{-- ---------------------------------------------------------------- fill bands --}}
<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between gap-2"><span><i class="bi bi-bar-chart-steps me-1 text-primary"></i> How full the rooms are</span>
        <span class="small text-muted fw-normal">Share of each program's checked classes by % of seats taken</span></div>
    <div class="card-body">
        <div class="fit-band-legend mb-3">
            @foreach(SeatCheckService::BANDS as $k => $b)<span><i style="background:{{ $bandColors[$k] }}"></i>{{ $b[2] }}</span>@endforeach
        </div>
        @foreach($data['dist'] as $code => $bands)
            @php $total = array_sum($bands); @endphp
            <div class="fit-band-row {{ $code === 'ALL' ? 'all' : '' }}">
                <div class="fit-band-name">{{ $code === 'ALL' ? 'All' : $code }} <span class="text-muted small">{{ $total }}</span></div>
                <div class="fit-band-bar">
                    @foreach($bands as $k => $n)
                        @if($n)<span style="width:{{ $n * 100 / $total }}%; background:{{ $bandColors[$k] }}" title="{{ SeatCheckService::BANDS[$k][2] }}: {{ $n }} ({{ round($n * 100 / $total) }}%)">@if($n * 100 / $total >= 7){{ round($n * 100 / $total) }}%@endif</span>@endif
                    @endforeach
                </div>
            </div>
        @endforeach
        <details class="mt-3 small"><summary class="text-muted">Show as a table</summary>
            <table class="table table-sm mt-2 mb-0"><thead><tr><th>Academic Program</th>@foreach(SeatCheckService::BANDS as $b)<th class="text-end">{{ $b[2] }}</th>@endforeach</tr></thead>
                <tbody>@foreach($data['dist'] as $code => $bands)<tr><td>{{ $code === 'ALL' ? 'All' : $code }}</td>@foreach($bands as $n)<td class="text-end">{{ $n }}</td>@endforeach</tr>@endforeach</tbody></table>
        </details>
    </div>
</div>

<div class="row g-3 mb-4">
    {{-- ---------------------------------------------------------------- buildings --}}
    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-buildings me-1 text-primary"></i> By building and room type</div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light"><tr><th>Building</th><th>Type</th><th class="text-end">Checked</th><th class="text-end text-danger">Over</th><th class="text-end">Full</th><th class="text-end">Avg fill</th><th class="text-end" title="Students without a seat">No seat</th><th class="text-end" title="Empty seats in rooms that fit">Empty</th></tr></thead>
                    <tbody>
                    @foreach($data['places'] as $p)
                        <tr><td>{{ $p['building'] }}</td><td>{{ $p['type'] === 'lab' ? 'Labs' : 'Classrooms' }}</td><td class="text-end">{{ $p['checked'] }}</td>
                            <td class="text-end fw-semibold {{ $p['over'] ? 'text-danger' : 'text-muted' }}">{{ $p['over'] }}</td><td class="text-end">{{ $p['near'] }}</td>
                            <td class="text-end">{{ $p['avg_fill'] }}%</td><td class="text-end {{ $p['excess'] ? 'text-danger' : 'text-muted' }}">{{ $p['excess'] }}</td><td class="text-end">{{ number_format($p['empty']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    {{-- ---------------------------------------------------------------- courses --}}
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between"><span><i class="bi bi-journal-bookmark me-1 text-primary"></i> Courses that do not fit</span>
                <span class="small text-muted fw-normal">most overloaded first · {{ $data['courses']->count() }} courses</span></div>
            <div class="table-responsive fit-room-scroll">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light"><tr><th>Course</th><th>Sections (students)</th><th class="text-end">Classes</th><th class="text-end text-danger">Over</th><th class="text-end">Full</th><th class="text-end">Fullest</th></tr></thead>
                    <tbody>
                    @forelse($data['courses'] as $c)
                        <tr>
                            <td><a href="{{ $link(['q' => $c['code'], 'department_id' => $c['department']->id]) }}#all-classes" class="fw-semibold text-decoration-none">{{ $c['code'] }}</a>
                                <span class="text-muted small">· {{ $c['department']->code }}</span>
                                @if($c['title'])<div class="small text-muted">{{ $c['title'] }}</div>@endif</td>
                            <td class="small">{{ collect($c['sections'])->map(fn ($n, $k) => $k.' '.$n)->join(' · ') }}</td>
                            <td class="text-end">{{ $c['classes'] }}</td>
                            <td class="text-end fw-semibold {{ $c['over'] ? 'text-danger' : 'text-muted' }}">{{ $c['over'] }}</td>
                            <td class="text-end">{{ $c['near'] }}</td>
                            <td class="text-end text-nowrap {{ $c['worst'] > 100 ? 'text-danger fw-semibold' : '' }}">{{ $c['worst'] }}%</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-success py-3"><i class="bi bi-check-circle-fill me-1"></i>Every course fits its rooms.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- ---------------------------------------------------------------- underused --}}
<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between gap-2"><span><i class="bi bi-arrow-down-up me-1 text-success"></i> Big rooms with small classes</span>
        <span class="small text-muted fw-normal">Rooms of 40+ seats less than half filled. Where an overloaded class runs at the same time and fits, a swap helps both.</span></div>
    <div class="table-responsive fit-room-scroll">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>When</th><th>Room</th><th>Class</th><th class="text-end">Students</th><th class="text-end">Seats</th><th class="text-end">Empty</th><th>Could take instead</th></tr></thead>
            <tbody>
            @forelse($data['underused'] as $s)
                <tr>
                    <td class="text-nowrap"><strong>{{ Days::short($s['day']) }}</strong> {{ Time::range($s['start'], $s['end']) }}</td>
                    <td class="text-nowrap"><a href="{{ route('rooms.show', $s['room']) }}">{{ $s['room']->label() }}</a></td>
                    <td class="small">{{ $classNames($s) }}</td>
                    <td class="text-end">{{ $s['students'] }}</td>
                    <td class="text-end">{{ $s['seats'] }}</td>
                    <td class="text-end fw-semibold">{{ $s['empty'] }}</td>
                    <td class="small">
                        @forelse($s['could_take'] as $o)
                            <div><i class="bi bi-arrow-left-right text-primary me-1"></i>{{ $classNames($o) }}: {{ $o['students'] }} students now in {{ $o['room']->label() }} ({{ $o['seats'] }} seats)</div>
                        @empty
                            <span class="text-muted">no overloaded class at this time</span>
                        @endforelse
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-3">No big room is left mostly empty.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif
@endif
@endsection
