@extends('layouts.app')
@section('title', 'Room allocation')
@section('content')
@php
    $maxRooms = max(1, $rows->max('classrooms') ?? 1);
    $buildingNames = ['TB' => 'Textile Building (TB)', 'MB' => 'Main Building (MB)', 'BASEMENT' => 'Basement'];
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
    <div>
        <div class="eyebrow mb-1">{{ $semester?->name ?? 'No semester' }}</div>
        <h3 class="page-title">Classroom allocation by department</h3>
        <div class="page-sub">How many classrooms and labs each department holds, for the day and evening shifts.</div>
    </div>
    <div class="d-flex gap-2 d-print-none">
        @if(auth()->user()->hasGlobalAccess())
            <a href="{{ route('admin.allocations') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-sliders me-1"></i>Edit allocation</a>
        @endif
        <button onclick="window.print()" class="btn btn-light btn-sm"><i class="bi bi-printer me-1"></i>Print</button>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="kpi"><span class="kpi-icon"><i class="bi bi-door-open"></i></span>
            <div class="label">Classrooms</div><div class="value">{{ $totals['classrooms'] }}</div>
            <div class="hint">{{ number_format($totals['seats']) }} seats in total</div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi"><span class="kpi-icon green"><i class="bi bi-check2-square"></i></span>
            <div class="label">Allocated</div><div class="value">{{ $totals['allocated'] }}</div>
            <div class="hint">classrooms given to a department</div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi"><span class="kpi-icon violet"><i class="bi bi-pc-display"></i></span>
            <div class="label">Labs</div><div class="value">{{ $totals['labs'] }}</div>
            <div class="hint">specialised rooms</div></div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi"><span class="kpi-icon amber"><i class="bi bi-building"></i></span>
            <div class="label">Departments</div><div class="value">{{ $totals['departments'] }}</div>
            <div class="hint">holding at least one room</div></div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-table me-1 text-primary"></i> Department summary</span>
        <span class="small text-muted fw-normal">Sorted by number of classrooms</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>Department</th>
                <th class="text-end">Day</th>
                <th class="text-end">Evening</th>
                <th style="min-width:220px">Classrooms</th>
                <th class="text-end">Labs</th>
                <th class="text-end">Seats</th>
                <th class="text-end">Classes / week</th>
                <th class="d-print-none"></th>
            </tr>
            </thead>
            <tbody>
            @foreach($rows as $r)
                @php $d = $r['department']; @endphp
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <span class="dept-swatch" style="background:{{ $d->color }}"></span>
                            <div class="lh-sm">
                                <div class="fw-semibold">{{ $d->code }}</div>
                                <div class="small text-muted">{{ $d->name }}</div>
                            </div>
                        </div>
                    </td>
                    <td class="text-end">{{ $r['day'] }}</td>
                    <td class="text-end">{{ $r['evening'] }}</td>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <div class="bar-track flex-grow-1"><div class="bar-fill" style="width:{{ round($r['classrooms'] / $maxRooms * 100) }}%"></div></div>
                            <span class="fw-bold" style="min-width:1.6rem">{{ $r['classrooms'] }}</span>
                        </div>
                    </td>
                    <td class="text-end">{{ $r['labs'] }}</td>
                    <td class="text-end">{{ number_format($r['seats']) }}</td>
                    <td class="text-end">{{ number_format($r['classes']) }}</td>
                    <td class="text-end d-print-none"><a href="{{ route('reports.department', $d) }}" class="btn btn-sm btn-light text-nowrap">Report <i class="bi bi-chevron-right"></i></a></td>
                </tr>
            @endforeach
            </tbody>
            <tfoot>
            <tr class="fw-semibold">
                <td>Total</td>
                <td class="text-end">{{ $rows->sum('day') }}</td>
                <td class="text-end">{{ $rows->sum('evening') }}</td>
                <td><span class="small text-muted fw-normal">a room shared by day and evening departments counts for both</span></td>
                <td class="text-end">{{ $rows->sum('labs') }}</td>
                <td class="text-end">{{ number_format($rows->sum('seats')) }}</td>
                <td class="text-end">{{ number_format($rows->sum('classes')) }}</td>
                <td class="d-print-none"></td>
            </tr>
            </tfoot>
        </table>
    </div>
</div>

<h5 class="fw-bold mb-3">Rooms held by each department</h5>
<div class="row g-3">
    @foreach($rows as $r)
        @php $d = $r['department']; @endphp
        <div class="col-md-6 col-xxl-4 break-avoid">
            <div class="card alloc-card h-100" style="--dept: {{ $d->color }}">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div>
                            {!! $d->badge() !!}
                            <div class="fw-semibold mt-1">{{ $d->name }}</div>
                            <div class="small text-muted">{{ ucfirst($d->shift) }} programme</div>
                        </div>
                        <div class="text-end">
                            <div class="big">{{ $r['classrooms'] }}</div>
                            <div class="small text-muted">classrooms</div>
                        </div>
                    </div>
                    <div class="d-flex gap-3 small mb-3 text-muted">
                        <span><i class="bi bi-sun me-1"></i>{{ $r['day'] }} day</span>
                        <span><i class="bi bi-moon-stars me-1"></i>{{ $r['evening'] }} evening</span>
                        <span><i class="bi bi-pc-display me-1"></i>{{ $r['labs'] }} labs</span>
                    </div>
                    @foreach(['TB', 'MB', 'BASEMENT'] as $b)
                        @if(isset($r['by_building'][$b]))
                            <div class="small fw-semibold text-muted mb-1">{{ $buildingNames[$b] }}</div>
                            <div class="mb-2">
                                @foreach($r['by_building'][$b] as $room)
                                    @php $shifts = $r['shift_of'][$room->id] ?? []; @endphp
                                    <a href="{{ route('rooms.show', $room) }}" class="room-pill {{ $room->type === 'lab' ? 'lab' : '' }}" title="{{ $room->type === 'lab' ? ($room->lab_name ?: 'Lab') : 'Classroom' }}{{ $room->capacity ? ' · '.$room->capacity.' seats' : '' }}">
                                        {{ $room->number }}
                                        @if(count($shifts) === 1)<span class="shift">{{ $shifts[0] === 'day' ? 'D' : 'E' }}</span>@endif
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        </div>
    @endforeach
</div>
<div class="mt-2">@include('partials.legend', ['items' => [
    [['style' => 'background:linear-gradient(90deg,#2563eb,#dc2626,#16a34a)'], 'square beside a department = its colour (used on every routine and chart)'],
    [['html' => '<span class="room-pill">101</span>'], 'classroom'],
    [['html' => '<span class="room-pill lab">101</span>'], 'lab'],
    [['html' => '<span class="room-pill">101 <span class="shift">D</span></span>'], 'day shift only'],
    [['html' => '<span class="room-pill">101 <span class="shift">E</span></span>'], 'evening shift only (no letter = both shifts)'],
]])</div>

@if($unassigned->isNotEmpty())
    <div class="card mt-4">
        <div class="card-header"><i class="bi bi-question-circle me-1 text-warning"></i> Rooms not allocated to a department</div>
        <div class="card-body">
            @foreach($unassigned as $note => $list)
                <div class="mb-2">
                    <div class="small fw-semibold text-muted mb-1">{{ $note }} ({{ $list->unique('room_id')->count() }})</div>
                    @foreach($list->unique('room_id')->sortBy(fn ($a) => $a->room->code) as $a)
                        <a href="{{ route('rooms.show', $a->room) }}" class="room-pill">{{ $a->room->label() }}</a>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
@endif
@endsection
