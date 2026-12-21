@extends('layouts.app')
@section('title', $department->code.' report')
@section('content')
@use(App\Support\Days)
<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="page-title"><span class="badge" style="background:{{ $department->color }};color:{{ $department->textColor() }}">{{ $department->code }}</span> {{ $department->name }}</h3>
        <div class="page-sub">{{ $semester?->name }} routine and room usage.</div>
    </div>
    <div class="d-flex gap-2 d-print-none">
        <a class="btn btn-outline-primary btn-sm" href="{{ route('timetable', ['department_id' => $department->id]) }}"><i class="bi bi-grid-3x3-gap"></i> Timetable view</a>
        <button onclick="window.print()" class="btn btn-outline-secondary btn-sm"><i class="bi bi-printer"></i></button>
    </div>
</div>

@include('partials.dash-filters', ['action' => route('reports.department', $department), 'deptOptions' => null])

@if($row)
<div class="row g-3 mb-3">
    <div class="col-6 col-md-2"><div class="kpi accent"><div class="label">Rank</div><div class="value">{{ $row['rank'] ? '#'.$row['rank'] : '—' }}</div><div class="hint">of {{ $rankOf }} departments</div></div></div>
    <div class="col-6 col-md-2"><div class="kpi"><div class="label">Score</div><div class="value">{{ $row['score'] ?? '—' }}</div><div class="hint">room-efficiency score</div></div></div>
    <div class="col-6 col-md-2"><div class="kpi"><div class="label">Classes / week</div><div class="value">{{ $row['classes'] }}</div><div class="hint">{{ $row['hours'] }} contact hours</div></div></div>
    <div class="col-6 col-md-2"><div class="kpi"><div class="label">Allocated rooms</div><div class="value">{{ $row['allocated_rooms'] }}</div><div class="hint">uses {{ $row['rooms_used'] }} rooms</div></div></div>
    <div class="col-6 col-md-2"><div class="kpi"><div class="label">Use of own rooms</div><div class="value">{{ $row['alloc_util'] ?? '—' }}%</div><div class="hint">{{ $row['idle_allocated'] }} idle slots</div></div></div>
    <div class="col-6 col-md-2"><div class="kpi"><div class="label">Room clashes</div><div class="value {{ $row['clashes'] ? 'text-danger' : 'text-success' }}">{{ $row['clashes'] }}</div><div class="hint">peak: {{ $row['peak_slot'] ?? '—' }}</div></div></div>
</div>
@endif

@if($stats)
<div class="mb-3">
    @include('analytics._capacity', ['cap' => $capView ?? $stats])
</div>
<div class="mb-3">
    @if($capView)
        @include('analytics._heatmap', ['heatmap' => $capView['heatmap'], 'slots' => $capView['slots'], 'days' => $capView['days'], 'scope' => $capView['scope'], 'rowLabels' => $capView['rowLabels']])
    @else
        @include('analytics._heatmap', ['heatmap' => $stats['heatmap'], 'slots' => $stats['slots'], 'days' => $stats['days'], 'scope' => $stats['scope']])
    @endif
</div>
@if($dated)<div class="mb-3">@include('analytics._dates')</div>@endif
@endif

<div class="row g-3">
    <div class="col-lg-9">
        @foreach(Days::ALL as $code => $name)
            @continue(! isset($byDay[$code]))
            <div class="card mb-2 break-avoid">
                <div class="card-header">{{ $name }} <span class="badge bg-secondary">{{ $byDay[$code]->count() }}</span></div>
                <div class="card-body p-0">
                    <table class="table table-sm table-striped mb-0">
                        <thead><tr><th>Time</th><th>Room</th><th>Course</th><th>Section</th><th>Faculty</th><th>Type</th></tr></thead>
                        @foreach($byDay[$code] as $c)
                            <tr><td class="text-nowrap">{{ $c->timeRange() }}</td><td><a href="{{ route('rooms.show', $c->room) }}">{{ $c->room->label() }}</a></td><td>{{ $c->course_code }}</td><td>{{ $c->section }}</td><td>{{ $c->faculty }}</td>
                                <td>{{ ucfirst($c->class_type) }}{{ $c->week_pattern !== 'all' ? ' ('.$c->week_pattern.')' : '' }}</td></tr>
                        @endforeach
                    </table>
                </div>
            </div>
        @endforeach
        @if($classes->isEmpty())<div class="alert alert-info">No routine uploaded for {{ $department->code }} in {{ $semester?->name }} yet.</div>@endif
    </div>
    <div class="col-lg-3">
        <div class="card">
            <div class="card-header">Allocated rooms</div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    @forelse($allocations->sortBy(fn($a) => $a->room->number) as $a)
                        <tr><td><a href="{{ route('rooms.show', $a->room) }}">{{ $a->room->label() }}</a></td><td>{{ ucfirst($a->shift) }}</td><td>{{ $a->room->capacity }}</td></tr>
                    @empty
                        <tr><td class="text-muted">None</td></tr>
                    @endforelse
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
