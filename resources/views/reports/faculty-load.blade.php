@extends('layouts.app')
@section('title', 'Teacher load')
@section('content')
@php
    use App\Support\Days;
    use App\Support\Heat;
    $bandStyle = ['Overload' => 'danger', 'High' => 'warning', 'Normal' => 'success', 'Light' => 'secondary'];
    $bandIcon = ['Overload' => 'exclamation-octagon-fill', 'High' => 'arrow-up-circle-fill', 'Normal' => 'check-circle-fill', 'Light' => 'dash-circle'];
    $sortLink = fn ($k) => request()->fullUrlWithQuery(['sort' => $k]);
    $dayMax = max(1, $rows->flatMap(fn ($r) => $r['per_day'])->max() ?? 1);
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
    <div>
        <div class="eyebrow mb-1">{{ $semester?->name }} · Report</div>
        <h3 class="page-title">Teacher-wise load</h3>
        <div class="page-sub">Weekly teaching load of every teacher (by initials in the routine), with day-by-day hours, clashes and invigilation duty.</div>
    </div>
    <div class="d-flex gap-2 d-print-none">
        <a href="{{ route('reports.faculty-load.export', request()->query()) }}" class="btn btn-light btn-sm"><i class="bi bi-filetype-csv me-1 text-success"></i>CSV</a>
        <button onclick="window.print()" class="btn btn-light btn-sm"><i class="bi bi-printer me-1"></i>Print</button>
    </div>
</div>

<form method="GET" class="card mb-3 d-print-none">
    <input type="hidden" name="sort" value="{{ $sort }}">
    <div class="card-body py-3">
        <div class="row g-2 align-items-end">
            <div class="col-sm-6 col-lg-3">
                <label class="form-label">Department</label>
                <select name="department_id" class="form-select form-select-sm">
                    <option value="">{{ auth()->user()->isDeptAdmin() && ! auth()->user()->hasGlobalAccess() ? "All my departments" : "All departments" }}</option>
                    @foreach($departments as $d)<option value="{{ $d->id }}" @selected($departmentId === $d->id)>{{ $d->code }} — {{ $d->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-sm-6 col-lg-2"><label class="form-label">Teacher / course</label><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="TAS or CSE 1101"></div>
            <div class="col-6 col-lg-2">
                <label class="form-label">Load</label>
                <select name="band" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach(array_keys($bands) as $b)<option @selected(request('band') === $b)>{{ $b }}</option>@endforeach
                </select>
            </div>
            <div class="col-3 col-lg-1"><label class="form-label">Max h/wk</label><input type="number" step="0.5" name="max" value="{{ $limits['max'] }}" class="form-control form-control-sm"></div>
            <div class="col-3 col-lg-1"><label class="form-label">Min h/wk</label><input type="number" step="0.5" name="min" value="{{ $limits['min'] }}" class="form-control form-control-sm"></div>
            <div class="col-auto"><button class="btn btn-primary btn-sm">Apply</button></div>
        </div>
    </div>
</form>

<div class="row g-3 mb-3">
    <div class="col-6 col-xl-2"><div class="mini-stat"><div class="label">Teachers</div><div class="value">{{ $summary['teachers'] }}</div></div></div>
    <div class="col-6 col-xl-2"><div class="mini-stat"><div class="label">Total hours / week</div><div class="value">{{ number_format($summary['hours'], 1) }}</div></div></div>
    <div class="col-6 col-xl-2"><div class="mini-stat"><div class="label">Average</div><div class="value">{{ $summary['avg'] }} h</div><div class="hint">median {{ $summary['median'] }} h</div></div></div>
    <div class="col-6 col-xl-2"><div class="mini-stat"><div class="label">Highest load</div><div class="value">{{ $summary['max'] }} h</div></div></div>
    <div class="col-12 col-xl-4">
        <div class="mini-stat">
            <div class="label mb-1">Load distribution · Overload &gt; {{ $limits['max'] }} h · High &gt; {{ $limits['high'] }} h · Light &lt; {{ $limits['min'] }} h</div>
            <div class="d-flex flex-wrap gap-2">
                @foreach($bands as $b => $n)
                    <a href="{{ request()->fullUrlWithQuery(['band' => request('band') === $b ? null : $b]) }}" class="band-pill text-{{ $bandStyle[$b] }}-emphasis bg-{{ $bandStyle[$b] }}-subtle {{ request('band') === $b ? 'active' : '' }}">
                        <i class="bi bi-{{ $bandIcon[$b] }}"></i> {{ $b }} <b>{{ $n }}</b>
                    </a>
                @endforeach
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 load-table">
            <thead>
            <tr>
                <th><a href="{{ $sortLink('faculty') }}" class="sort {{ $sort === 'faculty' ? 'on' : '' }}">Teacher</a></th>
                <th>Load</th>
                <th style="min-width:180px"><a href="{{ $sortLink('hours') }}" class="sort {{ $sort === 'hours' ? 'on' : '' }}">Contact hours / week</a></th>
                <th class="text-end"><a href="{{ $sortLink('classes') }}" class="sort {{ $sort === 'classes' ? 'on' : '' }}">Classes</a></th>
                <th class="text-end"><a href="{{ $sortLink('courses') }}" class="sort {{ $sort === 'courses' ? 'on' : '' }}">Courses</a></th>
                <th class="text-end"><a href="{{ $sortLink('sections') }}" class="sort {{ $sort === 'sections' ? 'on' : '' }}">Sections</a></th>
                <th style="min-width:190px">Hours by day <span class="fw-normal text-lowercase">(sat → fri)</span></th>
                <th class="text-end"><a href="{{ $sortLink('max_day') }}" class="sort {{ $sort === 'max_day' ? 'on' : '' }}">Busiest day</a></th>
                <th class="text-end" title="Longest run of back-to-back classes (gap of 15 minutes or less)">Run</th>
                <th class="text-end">Evening</th>
                <th class="text-end">Clashes</th>
                <th class="text-end" title="Exam invigilation duties">Invig.</th>
                <th class="text-end">Cancelled</th>
            </tr>
            </thead>
            <tbody>
            @forelse($rows as $r)
                <tr>
                    <td class="text-nowrap">
                        <a href="{{ route('routine', ['view' => 'faculty', 'department_id' => $r['department']->id, 'faculty' => $r['faculty']]) }}" class="d-flex align-items-center gap-2 text-body">
                            <span class="avatar avatar-sm{{ strlen($r['faculty']) > 2 ? ' avatar-3' : '' }}" style="background:{{ $r['department']->color }};color:{{ $r['department']->textColor() }}">{{ Str::limit($r['faculty'], 3, '') }}</span>
                            <span class="lh-sm"><span class="fw-semibold d-block">{{ $r['faculty'] }}</span><small class="text-muted">{{ $r['department']->code }} · {{ $r['theory'] }} theory · {{ $r['lab'] }} lab</small></span>
                        </a>
                    </td>
                    <td><span class="badge text-bg-{{ $bandStyle[$r['band']] }} {{ $r['band'] === 'High' ? 'text-dark' : '' }}"><i class="bi bi-{{ $bandIcon[$r['band']] }} me-1"></i>{{ $r['band'] }}</span></td>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <div class="bar-track flex-grow-1 position-relative">
                                <div class="bar-fill" style="width:{{ min(100, round($r['hours'] / $maxHours * 100)) }}%"></div>
                                <span class="limit-mark" style="left:{{ min(100, round($limits['max'] / $maxHours * 100)) }}%" title="Max {{ $limits['max'] }} h"></span>
                            </div>
                            <b style="width:2.6rem" class="text-end">{{ $r['hours'] }}</b>
                        </div>
                    </td>
                    <td class="text-end">{{ $r['classes'] }}</td>
                    <td class="text-end" title="{{ implode(', ', $r['course_list']) }}">{{ $r['courses'] }}</td>
                    <td class="text-end">{{ $r['sections'] }}</td>
                    <td>
                        <div class="day-strip">
                            @foreach(Days::codes() as $d)
                                @php $h = $r['per_day'][$d] ?? 0; @endphp
                                <span style="background:{{ Heat::bg($h, $dayMax) }};color:{{ Heat::fg($h, $dayMax) }}" title="{{ Days::name($d) }}: {{ $h }} h">{{ $h ? rtrim(rtrim(number_format($h, 1), '0'), '.') : '' }}</span>
                            @endforeach
                        </div>
                    </td>
                    <td class="text-end text-nowrap">{{ $r['max_day'] }} h <span class="text-muted small">{{ $r['max_day_name'] }}</span></td>
                    <td class="text-end">{{ $r['run'] }}</td>
                    <td class="text-end">{{ $r['evening'] ?: '' }}</td>
                    <td class="text-end {{ $r['clashes'] ? 'text-danger fw-bold' : 'text-muted' }}">{{ $r['clashes'] ?: '–' }}</td>
                    <td class="text-end">{{ $r['invigilation'] ?: '' }}</td>
                    <td class="text-end">{{ $r['cancelled'] ?: '' }}</td>
                </tr>
            @empty
                <tr><td colspan="13" class="text-center text-muted py-5">No teachers found. Teachers are read from the faculty initials in the routine.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer small text-muted">
        Contact hours count odd/even-week labs as half. A class written for two teachers (e.g. <code>TAS/MLK</code>) counts for both.
        <b>Run</b> = most classes in a row with ≤ 15 min between them. <b>Clashes</b> = the teacher has two overlapping classes. Click a teacher to open their weekly routine.
    </div>
</div>
@endsection
