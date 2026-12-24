@extends('layouts.app')
@section('title', 'Room '.$room->label())
@section('content')
@use(App\Support\Days)
@php($pct = $total ? round($used / $total * 100) : 0)
<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="page-title"><i class="bi bi-door-closed text-primary"></i> Room {{ $room->label() }}
            @if($room->type === 'lab')<span class="badge bg-purple" style="background:#7c3aed">Lab</span>@endif {!! \App\Support\RoomOwners::tag($room->id) !!}</h3>
        <div class="page-sub">{{ $room->buildingLabel() }} · Floor {{ $room->floor ?? '—' }} · {{ $room->capacity ?? '?' }} seats
            @if($room->lab_name) · {{ $room->lab_name }} @endif
            @if($room->ownerDepartment) · Lab of {{ $room->ownerDepartment->code }} @endif
        </div>
    </div>
    <div class="d-flex gap-2 d-print-none">
        @auth @if(auth()->user()->canEditSchedules())
            <a href="{{ route('bookings.create', ['room_id' => $room->id]) }}" class="btn btn-success btn-sm"><i class="bi bi-bookmark-plus"></i> Book this room</a>
        @endif @endauth
        <button onclick="window.print()" class="btn btn-outline-secondary btn-sm"><i class="bi bi-printer"></i></button>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-3"><div class="kpi accent"><div class="label">Weekly utilisation</div><div class="value">{{ $pct }}%</div><div class="hint">{{ $used }} of {{ $total }} room-slots</div></div></div>
    <div class="col-md-3"><div class="kpi"><div class="label">Classes / week</div><div class="value">{{ $classes->count() }}</div><div class="hint">{{ $classes->pluck('department.code')->unique()->implode(', ') ?: '—' }}</div></div></div>
    <div class="col-md-6"><div class="kpi"><div class="label">Allocated to ({{ $semester?->name }})</div>
        <div class="mt-1">
            @forelse($allocations as $a)
                <span class="me-3">{{ ucfirst($a->shift) }}:
                    @if($a->department)<span class="badge" style="background:{{ $a->department->color }};color:{{ $a->department->textColor() }}">{{ $a->department->code }}</span>@else<span class="text-muted">{{ $a->note ?? '—' }}</span>@endif
                </span>
            @empty <span class="text-muted">Not allocated</span> @endforelse
        </div></div></div>
</div>

<div class="card mb-3">
    <div class="card-header">Weekly routine</div>
    <div class="tt-wrap">
        <table class="tt">
            <thead><tr><th class="room">Day</th>@foreach($slots as $s)<th>{{ $s->label }}<br><small class="fw-normal opacity-75">{{ $s->range() }}</small></th>@endforeach</tr></thead>
            <tbody>
            @foreach(Days::ALL as $code => $name)
                <tr>
                    <th class="room">{{ $name }}</th>
                    @foreach($slots as $s)
                        @php($items = $grid[$code][$s->id] ?? [])
                        <td class="{{ $items ? '' : 'free' }}">
                            @foreach($items as $c)
                                <div class="chip" style="background:{{ $c->department->color }};color:{{ $c->department->textColor() }}" title="{{ $c->timeRange() }}">
                                    <b>{{ $c->course_code }}</b> {{ $c->section }}
                                    <div class="meta">{{ $c->department->code }} · {{ $c->faculty }} · {{ $c->timeRange() }}{{ $c->week_pattern !== 'all' ? ' · '.ucfirst($c->week_pattern) : '' }}</div>
                                </div>
                            @endforeach
                        </td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-white">@include('partials.dept-legend')</div>
</div>

<div class="card">
    <div class="card-header">Upcoming bookings</div>
    <div class="card-body p-0">
        <table class="table table-sm mb-0">
            <thead><tr><th>Date</th><th>Time</th><th>Academic Program</th><th>Purpose</th><th>Status</th></tr></thead>
            @forelse($bookings as $b)
                <tr><td>{{ $b->date->format('D d M Y') }}</td><td>{{ $b->timeRange() }}</td><td>{!! $b->department->badge() !!}</td><td>{{ $b->purposeLabel() }}</td><td><span class="badge bg-{{ $b->statusColor() }}">{{ $b->statusLabel() }}</span></td></tr>
            @empty
                <tr><td colspan="5" class="text-muted">No upcoming bookings.</td></tr>
            @endforelse
        </table>
    </div>
</div>
@endsection
