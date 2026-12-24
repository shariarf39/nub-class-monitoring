@extends('layouts.app')
@section('title', 'Free-slot report')
@section('content')
@use(App\Support\Days)
@use(App\Support\Heat)
<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="page-title"><i class="bi bi-file-earmark-text text-primary"></i> Free classroom report — {{ Days::name($day) }}{{ $date ? ', '.$date->format('d M Y') : '' }}</h3>
        <div class="page-sub">For every time slot: how many rooms are busy and exactly which rooms are free. {{ $semester?->name }}.</div>
    </div>
    <button onclick="window.print()" class="btn btn-outline-secondary btn-sm d-print-none"><i class="bi bi-printer"></i> Print / PDF</button>
</div>

<form class="card mb-3 d-print-none" method="GET">
    <div class="card-body py-2 row g-2 align-items-end">
        <div class="col-auto">
            <label class="form-label small mb-0">Day</label>
            <select name="day" class="form-select form-select-sm">
                @foreach(Days::ALL as $k => $v)<option value="{{ $k }}" @selected($day === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="col-auto">
            <label class="form-label small mb-0">or date</label>
            <input type="date" name="date" value="{{ $date?->toDateString() }}" class="form-control form-control-sm">
        </div>
        @include('partials.filters')
        <div class="col-auto"><button class="btn btn-primary btn-sm">Show report</button></div>
    </div>
</form>

<div class="card mb-3 break-avoid">
    <div class="card-header">Summary</div>
    <div class="card-body p-0">
        <table class="table table-sm mb-0 align-middle">
            <thead class="table-light"><tr><th>Slot</th><th>Time</th><th class="text-end">Busy</th>@if($filters['type'] !== 'lab')<th class="text-end">Free classrooms</th>@endif @if($filters['type'] !== 'classroom')<th class="text-end">Free labs</th>@endif<th style="width:35%">Occupancy</th><th>Frequency</th></tr></thead>
            @foreach($report as $r)
                @if($r['break'])
                    <tr class="text-muted">
                        <td class="fw-semibold">{{ $r['slot']->label }}</td>
                        <td>{{ $r['slot']->range() }}</td>
                        <td colspan="{{ $filters['type'] ? 4 : 5 }}" class="break-cell"><i class="bi bi-cup-hot me-1"></i>{{ $r['break'] }} — not a slot, no room is booked or counted</td>
                    </tr>
                    @continue
                @endif
                <tr>
                    <td class="fw-semibold">{{ $r['slot']->label }}</td>
                    <td>{{ $r['slot']->range() }}</td>
                    <td class="text-end text-danger">{{ $r['busy_count'] }}</td>
                    @if($filters['type'] !== 'lab')<td class="text-end text-success fw-bold">{{ $r['free_class_count'] }}</td>@endif
                    @if($filters['type'] !== 'classroom')<td class="text-end fw-bold" style="color:#7c3aed">{{ $r['free_lab_count'] }}</td>@endif
                    <td><div class="progress"><div class="progress-bar" style="width:{{ $r['pct_busy'] }}%;background:{{ Heat::bg($r['pct_busy']) }}"></div></div><small class="text-muted">{{ $r['pct_busy'] }}% busy</small></td>
                    <td>{!! Heat::levelBadge(\App\Services\AnalyticsService::level($r['pct_busy'])) !!}</td>
                </tr>
            @endforeach
        </table>
    </div>
    <div class="card-footer bg-white">
        @include('partials.legend', ['title' => 'Busy level', 'items' => [
    [['html' => \App\Support\Heat::levelBadge('High')], '80% or more of rooms in use: high density'],
    [['html' => \App\Support\Heat::levelBadge('Medium')], '45–79%: moderate'],
    [['html' => \App\Support\Heat::levelBadge('Low')], 'under 45%'],
    [['html' => \App\Support\Heat::levelBadge('Idle')], 'no room in use'],
    [['style' => 'background:linear-gradient(90deg,#86efac 0 33%,#3b82f6 33% 66%,#dc2626 66%)'], 'bar colour: green = comfortable, blue = moderate, red = high density'],
]])
        @include('partials.legend', ['title' => 'Free rooms', 'class' => 'mt-1', 'items' => [
            ...($filters['type'] !== 'lab' ? [[['class' => 'bg-success'], 'classroom']] : []),
            ...($filters['type'] !== 'classroom' ? [[['class' => 'bg-secondary'], 'lab']] : []),
        ]])
    </div>
</div>

@if($evening)
    <div class="card mb-3 break-avoid border-secondary-subtle">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center bg-light">
            <span><i class="bi bi-moon-stars me-1"></i>Evening slots on {{ Days::name($day) }} — after working hours</span>
            <span class="badge bg-secondary"><i class="bi bi-lock me-1"></i>Cannot be booked</span>
        </div>
        <div class="card-body p-0">
            <div class="small text-muted px-3 py-2 border-bottom">Saturday to Thursday the day ends at 5:20 PM. These slots are used only by evening programmes' routine classes; they are not counted as free rooms and cannot be booked. On Friday every slot can be booked.</div>
            <table class="table table-sm mb-0 align-middle text-muted">
                <thead class="table-light"><tr><th>Slot</th><th>Time</th><th class="text-end">Routine classes running</th><th class="text-end">Rooms empty</th></tr></thead>
                @foreach($evening as $r)
                    <tr>
                        <td class="fw-semibold">{{ $r['slot']->label }}</td>
                        <td>{{ $r['slot']->range() }}</td>
                        <td class="text-end">{{ $r['busy_count'] }}</td>
                        <td class="text-end">{{ $r['free_count'] }}</td>
                    </tr>
                @endforeach
            </table>
        </div>
    </div>
@endif

@foreach(array_filter($report, fn ($r) => ! $r['break']) as $r)
    <div class="card mb-2 break-avoid">
        <div class="card-header d-flex justify-content-between">
            <span>{{ $r['slot']->label }} · {{ $r['slot']->range() }}</span>
            <span>
                @if($filters['type'] !== 'lab')<span class="text-success">{{ $r['free_class_count'] }} classrooms free</span>@endif
                @if(! $filters['type'])<span class="text-muted">·</span>@endif
                @if($filters['type'] !== 'classroom')<span style="color:#7c3aed">{{ $r['free_lab_count'] }} labs free</span>@endif
            </span>
        </div>
        <div class="card-body py-2">
            @if($filters['type'] !== 'lab')
                <div class="small fw-semibold text-muted mb-1"><i class="bi bi-easel me-1"></i>Classrooms</div>
                @forelse($r['free'] as $building => $rooms)
                    <div class="mb-1"><strong class="me-2">{{ $building }}:</strong>
                        @foreach($rooms as $room)
                            <a href="{{ route('rooms.show', $room) }}" class="badge text-decoration-none bg-success me-1 mb-1" title="{{ $room->capacity }} seats{{ isset($r['edge'][$room->id]) ? ' · a class runs a few minutes into this slot' : '' }}">{{ $room->number }}@isset($r['edge'][$room->id])<span class="fw-normal"> · {{ \App\Support\Time::range(\App\Support\Time::fromMinutes($r['edge'][$room->id][0]), \App\Support\Time::fromMinutes($r['edge'][$room->id][1])) }}</span>@endisset</a>
                        @endforeach
                    </div>
                @empty
                    <span class="text-danger small">No free classroom in this slot.</span>
                @endforelse
            @endif
            @if($filters['type'] !== 'classroom' && $r['free_labs']->isNotEmpty())
                <div class="small fw-semibold text-muted mt-2 mb-1"><i class="bi bi-pc-display me-1"></i>Labs</div>
                @foreach($r['free_labs'] as $building => $rooms)
                    <div class="mb-1"><strong class="me-2">{{ $building }}:</strong>
                        @foreach($rooms as $room)
                            <a href="{{ route('rooms.show', $room) }}" class="badge text-decoration-none bg-secondary me-1 mb-1" title="{{ $room->capacity }} seats {{ $room->lab_name }}">{{ $room->number }}@isset($r['edge'][$room->id])<span class="fw-normal"> · {{ \App\Support\Time::range(\App\Support\Time::fromMinutes($r['edge'][$room->id][0]), \App\Support\Time::fromMinutes($r['edge'][$room->id][1])) }}</span>@endisset</a>
                        @endforeach
                    </div>
                @endforeach
            @endif
        </div>
    </div>
@endforeach

<div class="card mt-3">
    <div class="card-header">Rooms with no class all day{{ $evening ? ' (8:00 AM – 5:20 PM)' : '' }} ({{ collect([$filters['type'] !== 'lab' ? $idleAllDay->where('type', '!=', 'lab')->count().' classrooms' : null, $filters['type'] !== 'classroom' ? $idleAllDay->where('type', 'lab')->count().' labs' : null])->filter()->implode(', ') }})</div>
    <div class="card-body">
        @foreach(['Classrooms' => $idleAllDay->where('type', '!=', 'lab'), 'Labs' => $idleAllDay->where('type', 'lab')] as $label => $list)
            @if($list->isNotEmpty())
                <div class="small fw-semibold text-muted mb-1 {{ $loop->first ? '' : 'mt-2' }}">{{ $label }}</div>
                @foreach($list as $room)
                    <a href="{{ route('rooms.show', $room) }}" class="badge bg-light text-dark border me-1 mb-1 text-decoration-none">{{ $room->label() }}</a>
                @endforeach
            @endif
        @endforeach
        @if($idleAllDay->isEmpty())
            <span class="text-muted">Every room has at least one class.</span>
        @endif
    </div>
</div>
@endsection
