@extends('layouts.app')
@section('title', 'Department rooms')
@section('content')
@php
    $day = $mine->where('shift', 'day');
    $eve = $mine->where('shift', 'evening');
    $shiftName = $shift === 'evening' ? 'Evening' : 'Day';
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
    <div>
        <div class="eyebrow mb-1">{{ $semester->name }} · Rooms</div>
        <h3 class="page-title">{{ $canMove ? 'Assign rooms to departments' : 'My department\'s rooms' }}</h3>
        <div class="page-sub">Choose which classrooms and labs belong to {{ $department->code }}. Everyone sees the owner on the room, timetable and room-finder pages.</div>
    </div>
    <a href="{{ route('reports.allocation') }}" class="btn btn-light btn-sm"><i class="bi bi-diagram-3 me-1"></i>All departments' rooms</a>
</div>

@if($departments->count() > 1)
    <div class="dept-picker mb-3">
        @foreach($departments as $d)
            <a href="{{ route('my-rooms', ['department_id' => $d->id, 'shift' => request('shift')]) }}" class="{{ $d->id === $department->id ? 'active' : '' }}">{{ $d->code }}</a>
        @endforeach
    </div>
@endif

{{-- current allocation --}}
<div class="card mb-3 focus-card" style="--dept: {{ $department->color }}">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="d-flex align-items-center gap-2">{!! $department->badge() !!} <b>{{ $department->name }}</b></span>
        <span class="small text-muted">{{ $mine->pluck('room_id')->unique()->count() }} rooms ·
            {{ $mine->filter(fn ($a) => $a->room?->type === 'classroom')->pluck('room_id')->unique()->count() }} classrooms ·
            {{ $mine->filter(fn ($a) => $a->room?->type === 'lab')->pluck('room_id')->unique()->count() }} labs ·
            {{ $mine->unique('room_id')->sum(fn ($a) => $a->room?->capacity) }} seats</span>
    </div>
    <div class="card-body">
        @foreach(['day' => [$day, 'sun', 'Day shift'], 'evening' => [$eve, 'moon-stars', 'Evening shift']] as $sk => [$list, $icon, $title])
            <div class="mb-3">
                <div class="small fw-semibold text-muted text-uppercase mb-2"><i class="bi bi-{{ $icon }} me-1"></i>{{ $title }} <span class="badge text-bg-light border">{{ $list->count() }}</span></div>
                <div class="d-flex flex-wrap gap-2">
                    @forelse($list as $a)
                        <span class="room-chip">
                            <a href="{{ route('rooms.show', $a->room_id) }}" class="text-body text-decoration-none"><b>{{ $a->room?->label() }}</b>
                                <small class="text-muted">{{ $a->room?->type === 'lab' ? 'Lab' : '' }} {{ $a->room?->capacity ? $a->room->capacity.' seats' : '' }}</small></a>
                            <form method="POST" action="{{ route('my-rooms.destroy', $a) }}" onsubmit="return confirm('Release {{ $a->room?->label() }} from {{ $department->code }}?')">
                                @csrf @method('DELETE')
                                <button class="btn-release" title="Release this room"><i class="bi bi-x-lg"></i></button>
                            </form>
                        </span>
                    @empty
                        <span class="small text-muted">No room for this shift yet.</span>
                    @endforelse
                </div>
            </div>
        @endforeach
    </div>
</div>

{{-- add rooms --}}
<form method="POST" action="{{ route('my-rooms.store') }}" class="card">
    @csrf
    <input type="hidden" name="department_id" value="{{ $department->id }}">
    <input type="hidden" name="shift" value="{{ $shift }}">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-plus-square me-1 text-primary"></i> Add rooms to {{ $department->code }} — {{ $shiftName }} shift</span>
        <span class="d-flex flex-wrap gap-2 align-items-center">
            <span class="btn-group btn-group-sm">
                <a href="{{ request()->fullUrlWithQuery(['shift' => 'day']) }}" class="btn {{ $shift === 'day' ? 'btn-primary' : 'btn-outline-primary' }}"><i class="bi bi-sun me-1"></i>Day</a>
                <a href="{{ request()->fullUrlWithQuery(['shift' => 'evening']) }}" class="btn {{ $shift === 'evening' ? 'btn-primary' : 'btn-outline-primary' }}"><i class="bi bi-moon-stars me-1"></i>Evening</a>
            </span>
            <span class="btn-group btn-group-sm">
                <a href="{{ request()->fullUrlWithQuery(['building' => null]) }}" class="btn {{ ! request('building') ? 'btn-secondary' : 'btn-outline-secondary' }}">All</a>
                @foreach(\App\Support\RoomCode::BUILDINGS as $k => $v)
                    <a href="{{ request()->fullUrlWithQuery(['building' => $k]) }}" class="btn {{ request('building') === $k ? 'btn-secondary' : 'btn-outline-secondary' }}">{{ $k === 'BASEMENT' ? 'Basement' : $k }}</a>
                @endforeach
            </span>
            <span class="btn-group btn-group-sm">
                <a href="{{ request()->fullUrlWithQuery(['type' => null]) }}" class="btn {{ ! request('type') ? 'btn-secondary' : 'btn-outline-secondary' }}">All types</a>
                <a href="{{ request()->fullUrlWithQuery(['type' => 'classroom']) }}" class="btn {{ request('type') === 'classroom' ? 'btn-secondary' : 'btn-outline-secondary' }}">Classrooms</a>
                <a href="{{ request()->fullUrlWithQuery(['type' => 'lab']) }}" class="btn {{ request('type') === 'lab' ? 'btn-secondary' : 'btn-outline-secondary' }}">Labs</a>
            </span>
        </span>
    </div>
    <div class="card-body">
        <div class="d-flex flex-wrap gap-3 small text-muted mb-3">
            <span><span class="legend-box free"></span> Not allocated: tick to take it</span>
            <span><span class="legend-box own"></span> Already {{ $department->code }}'s</span>
            <span><span class="legend-box other"></span> Another department's{{ $canMove ? ': ticking moves it to '.$department->code : ' (ask ACAD to move it)' }}</span>
            <span><i class="bi bi-mortarboard"></i> = {{ $department->code }} classes already held in the room</span>
        </div>
        <div class="room-pick-grid">
            @foreach($rooms as $r)
                @php
                    $a = $byRoom[$r->id] ?? null;
                    $owner = $a?->department;
                    $own = $owner && $owner->id === $department->id;
                    $other = $owner && ! $own;
                    $locked = $own || ($other && ! $canMove);
                @endphp
                <label class="room-pick {{ $own ? 'own' : ($other ? 'other' : 'free') }} {{ $locked ? 'locked' : '' }}" @if($other) style="--owner: {{ $owner->color }}" @endif>
                    <input type="checkbox" name="room_ids[]" value="{{ $r->id }}" class="form-check-input" @disabled($locked) @checked($own)>
                    <span class="rp-body">
                        <b>{{ $r->label() }}</b>
                        <small>{{ $r->type === 'lab' ? 'Lab' : 'Class' }}{{ $r->capacity ? ' · '.$r->capacity : '' }}</small>
                        @if($own)<small class="rp-owner">{{ $department->code }}</small>
                        @elseif($other)<small class="rp-owner" style="background:{{ $owner->color }};color:{{ $owner->textColor() }}">{{ $owner->code }}</small>
                        @elseif($a?->note)<small class="text-muted">{{ $a->note }}</small>@endif
                        @if($usage[$r->id] ?? 0)<small class="rp-use" title="{{ $department->code }} classes in this room"><i class="bi bi-mortarboard"></i> {{ $usage[$r->id] }}</small>@endif
                    </span>
                </label>
            @endforeach
        </div>
    </div>
    <div class="card-footer d-flex flex-wrap align-items-center gap-3 action-bar">
        <span class="small text-muted"><b id="pickCount">0</b> rooms ticked for {{ $department->code }} · {{ $shiftName }} shift</span>
        <button class="btn btn-primary ms-auto"><i class="bi bi-check2 me-1"></i>Allocate ticked rooms</button>
    </div>
</form>
@endsection

@push('scripts')
<script>
(() => {
    const boxes = [...document.querySelectorAll('.room-pick input:not(:disabled)')];
    const out = document.getElementById('pickCount');
    const upd = () => out.textContent = boxes.filter(b => b.checked).length;
    boxes.forEach(b => b.addEventListener('change', e => { b.closest('.room-pick').classList.toggle('picked', b.checked); upd(); }));
    upd();
})();
</script>
@endpush
