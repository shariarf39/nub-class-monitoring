@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
@php
    $hour = now()->hour;
    $greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $maxAlloc = max(1, $allocSummary->max('classrooms') ?? 1);
    $capView = $dated ? \App\Services\DateCapacityService::asCapacity($dated) : null;
    $capUsedPct = $capView ? round($capView['summary']['occupied_cells'] / max(1, $capView['summary']['total_cells']) * 100, 1) : null;
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div>
        <div class="eyebrow mb-1">{{ $semester?->name ?? 'No semester yet' }} · {{ now()->format('l, d M Y') }}</div>
        <h3 class="page-title">{{ $greet }}, {{ \Illuminate\Support\Str::before($user->name, ' ') ?: $user->name }}</h3>
        <div class="page-sub">{{ $user->roleLabel() }}{{ $user->designation ? ' · '.$user->designation : '' }}</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('now') }}" class="btn btn-light btn-sm"><span class="live-dot me-1"></span>Live now</a>
        <a href="{{ route('routine') }}" class="btn btn-light btn-sm"><i class="bi bi-calendar3-week me-1"></i>Routine viewer</a>
        <a href="{{ route('find-room') }}" class="btn btn-light btn-sm"><i class="bi bi-search me-1"></i>Find free room</a>
        @if($user->canEditSchedules())
            <a href="{{ route('bookings.create') }}" class="btn btn-light btn-sm"><i class="bi bi-bookmark-plus me-1"></i>Book a room</a>
            <a href="{{ route('schedules.create') }}" class="btn btn-light btn-sm"><i class="bi bi-plus-lg me-1"></i>Add classes</a>
            <a href="{{ route('imports.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-cloud-arrow-up me-1"></i>Upload routine</a>
        @endif
    </div>
</div>

@if($f)
    @include('partials.dash-filters', ['action' => route('dashboard'), 'deptOptions' => $pickerDepartments, 'allOption' => ! $own])
@endif

@if($stats)
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="kpi"><span class="kpi-icon"><i class="bi bi-speedometer"></i></span>
            <div class="label">{{ $own ? $stats['scope']['department']->code.' room use' : 'Room utilisation' }}</div><div class="value">{{ $capUsedPct ?? $stats['summary']['utilization'] }}%</div>
            <div class="hint">{{ $capView ? 'of room-slots, '.$capView['period']['label'] : ($own ? 'of its '.$stats['scope']['rooms'].' allocated room-slots' : 'of all room-slots in use') }}</div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi"><span class="kpi-icon green"><i class="bi bi-journal-bookmark"></i></span>
            <div class="label">Classes / week</div><div class="value">{{ number_format($stats['summary']['classes']) }}</div>
            <div class="hint">{{ $own ? $stats['scope']['department']->name : 'across all departments' }}</div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi"><span class="kpi-icon amber"><i class="bi bi-inbox"></i></span>
            <div class="label">Waiting for me</div><div class="value">{{ $pendingForMe->count() }}</div>
            <div class="hint"><a href="{{ route('bookings.approvals') }}">open approvals <i class="bi bi-arrow-right"></i></a></div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi"><span class="kpi-icon rose"><i class="bi bi-exclamation-triangle"></i></span>
            <div class="label">Room clashes</div><div class="value">{{ $stats['summary']['room_clashes'] }}</div>
            <div class="hint"><a href="{{ route('analytics') }}#clashes">review in analytics <i class="bi bi-arrow-right"></i></a></div></div>
    </div>
</div>

<div class="mb-4" id="capacity">
    @include('analytics._capacity', ['cap' => $capView ?? ($own ? $stats : $heat), 'showTable' => ! $own && ! $f['department_id']])
</div>

<div class="mb-4" id="heat">
    @if($capView)
        @include('analytics._heatmap', ['heatmap' => $capView['heatmap'], 'slots' => $capView['slots'], 'days' => $capView['days'], 'scope' => $capView['scope'], 'rowLabels' => $capView['rowLabels']])
    @else
        @include('analytics._heatmap', ['heatmap' => $heat['heatmap'], 'slots' => $heat['slots'], 'days' => $heat['days'], 'scope' => $heat['scope']])
    @endif
</div>
@if($dated)
    <div class="mb-4" id="dates">@include('analytics._dates')</div>
@endif
@endif

<div class="row g-3">
    <div class="col-xl-7">
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-diagram-3 me-1 text-primary"></i> {{ $own ? 'Classrooms allocated to my department' : 'Classrooms allocated per department' }}</span>
                <span class="d-flex gap-3">
                    @if($user->canEditSchedules())<a href="{{ route('my-rooms') }}" class="small fw-normal"><i class="bi bi-pencil-square"></i> {{ $own ? 'Set my rooms' : 'Assign rooms' }}</a>@endif
                    <a href="{{ route('reports.allocation') }}" class="small fw-normal">All departments <i class="bi bi-arrow-right"></i></a>
                </span>
            </div>
            <div class="card-body">
                @forelse($allocSummary as $a)
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <span class="dept-swatch" style="background:{{ $a['department']->color }}"></span>
                        <a href="{{ route('reports.department', $a['department']) }}" class="fw-semibold text-body" style="width:5.5rem">{{ $a['department']->code }}</a>
                        <div class="bar-track flex-grow-1"><div class="bar-fill" style="width:{{ round($a['classrooms'] / $maxAlloc * 100) }}%"></div></div>
                        <span class="fw-bold text-end" style="width:2rem">{{ $a['classrooms'] }}</span>
                        <span class="small text-muted text-end d-none d-sm-inline" style="width:4.2rem">{{ $a['labs'] ? $a['labs'].' labs' : '' }}</span>
                    </div>
                @empty
                    <div class="text-muted">No rooms allocated for this semester yet.</div>
                @endforelse
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><i class="bi bi-building me-1 text-primary"></i> {{ $user->hasGlobalAccess() ? 'All departments' : 'My departments' }}</div>
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead><tr><th>Department</th><th class="text-end">Classes</th><th class="text-end">Rooms</th><th class="text-end">Own-room use</th><th class="text-end">Rank</th><th></th></tr></thead>
                    <tbody>
                    @forelse($departments as $d)
                        @php($r = $deptRows->first(fn($x) => $x['department']->id === $d->id))
                        <tr>
                            <td><div class="d-flex align-items-center gap-2"><span class="dept-swatch" style="background:{{ $d->color }}"></span><div class="lh-sm"><div class="fw-semibold">{{ $d->code }}</div><div class="small text-muted d-none d-md-block">{{ $d->name }}</div></div></div></td>
                            <td class="text-end">{{ $classCounts[$d->id] ?? 0 }}</td>
                            <td class="text-end">{{ $r['allocated_rooms'] ?? 0 }}</td>
                            <td class="text-end">{{ isset($r['alloc_util']) ? $r['alloc_util'].'%' : '—' }}</td>
                            <td class="text-end">@if(($r['rank'] ?? null) === 1)<span class="badge text-bg-warning"><i class="bi bi-trophy"></i> 1</span>@else{{ $r['rank'] ?? '—' }}@endif</td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('reports.department', $d) }}" class="btn btn-sm btn-light">Report</a>
                                @if($user->canEditSchedules())<a href="{{ route('schedules.index', ['department_id' => $d->id]) }}" class="btn btn-sm btn-outline-primary">Routine</a>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-muted">No departments assigned to your account.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-inbox me-1 text-warning"></i> Waiting for my approval</span>
                <a href="{{ route('bookings.approvals') }}" class="small fw-normal">All <i class="bi bi-arrow-right"></i></a>
            </div>
            <div class="list-group list-group-flush">
                @forelse($pendingForMe as $b)
                    <a href="{{ route('bookings.show', $b) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-2">
                        {!! $b->department->badge() !!}
                        <div class="flex-grow-1 lh-sm">
                            <div class="fw-semibold">{{ $b->room->label() }}</div>
                            <div class="small text-muted">{{ $b->date->format('D, d M') }} · {{ $b->timeRange() }}</div>
                        </div>
                        <span class="small text-muted">#{{ $b->id }}</span>
                    </a>
                @empty
                    <div class="list-group-item text-muted"><i class="bi bi-check2-circle text-success me-1"></i>Nothing waiting.</div>
                @endforelse
            </div>
        </div>
        <div class="card">
            <div class="card-header"><i class="bi bi-calendar-event me-1 text-primary"></i> Upcoming bookings</div>
            <div class="list-group list-group-flush">
                @forelse($myBookings as $b)
                    <a href="{{ route('bookings.show', $b) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-3">
                        <div class="text-center lh-1" style="width:2.6rem">
                            <div class="small text-muted text-uppercase">{{ $b->date->format('M') }}</div>
                            <div class="fs-5 fw-bold">{{ $b->date->format('d') }}</div>
                        </div>
                        <div class="flex-grow-1 lh-sm">
                            <div class="fw-semibold">{{ $b->room->label() }} <span class="small text-muted fw-normal">· {{ $b->department->code }}</span></div>
                            <div class="small text-muted text-truncate">{{ $b->timeRange() }} · {{ $b->title }}</div>
                        </div>
                        <span class="badge bg-{{ $b->statusColor() }}">{{ $b->statusLabel() }}</span>
                    </a>
                @empty
                    <div class="list-group-item text-muted">No upcoming bookings.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
