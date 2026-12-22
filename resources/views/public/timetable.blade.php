@extends('layouts.app')
@section('title', 'Timetable')
@section('content')
@use(App\Support\Days)
@use(App\Support\Time)
<div class="d-flex flex-wrap justify-content-between align-items-end mb-2">
    <div>
        <h3 class="page-title"><i class="bi bi-grid-3x3-gap text-primary"></i> Room timetable — {{ Days::name($day) }}{{ $date ? ', '.$date->format('d M Y') : '' }}</h3>
        <div class="page-sub">Every room × time slot, colour-coded by department. Striped green = free. {{ $parity ? 'Showing '.$parity.'-week labs.' : 'Odd/even-week labs are both shown.' }}</div>
    </div>
    <button onclick="window.print()" class="btn btn-outline-secondary btn-sm d-print-none"><i class="bi bi-printer"></i> Print</button>
</div>

@php
    $ttDate = $date ?? null;
    $ttBase = $ttDate ?? today();
    $ttGo = fn (array $q) => request()->fullUrlWithQuery($q);
    $ttMine = auth()->user()->managedDepartmentIds();
    $ttDept = $filters['department_id'] ? $departments->firstWhere('id', $filters['department_id']) : null;
@endphp
<form class="card filter-bar mb-2 d-print-none" method="GET">
    <div class="card-body py-2">
        <div class="row g-2 align-items-end">
            <div class="col-auto">
                <label class="form-label small mb-0">Date</label>
                <div class="input-group input-group-sm">
                    <a class="btn btn-outline-primary" href="{{ $ttGo(['date' => $ttBase->copy()->subDay()->toDateString(), 'day' => null]) }}" title="Previous day"><i class="bi bi-chevron-left"></i></a>
                    <input type="date" name="date" value="{{ $ttDate?->toDateString() }}" class="form-control" onchange="this.form.submit()" style="max-width:10rem">
                    <a class="btn btn-outline-primary" href="{{ $ttGo(['date' => $ttBase->copy()->addDay()->toDateString(), 'day' => null]) }}" title="Next day"><i class="bi bi-chevron-right"></i></a>
                </div>
            </div>
            <div class="col-auto">
                <label class="form-label small mb-0">Department</label>
                <select name="department_id" class="form-select form-select-sm">
                    <option value="">All departments</option>
                    @if($ttMine && count($ttMine) < $departments->count())
                        <optgroup label="My departments">@foreach($departments->whereIn('id', $ttMine) as $d)<option value="{{ $d->id }}" @selected($filters['department_id'] === $d->id)>{{ $d->code }} — {{ $d->name }}</option>@endforeach</optgroup>
                        <optgroup label="Other departments">@foreach($departments->whereNotIn('id', $ttMine) as $d)<option value="{{ $d->id }}" @selected($filters['department_id'] === $d->id)>{{ $d->code }} — {{ $d->name }}</option>@endforeach</optgroup>
                    @else
                        @foreach($departments as $d)<option value="{{ $d->id }}" @selected($filters['department_id'] === $d->id)>{{ $d->code }} — {{ $d->name }}</option>@endforeach
                    @endif
                </select>
            </div>
            @include('partials.filters')
            <div class="col-auto">
                <label class="form-label small mb-0">Shift</label>
                <select name="shift" class="form-select form-select-sm">
                    <option value="">Day + evening</option>
                    <option value="day" @selected($filters['shift']==='day')>Day slots</option>
                    <option value="evening" @selected($filters['shift']==='evening')>Evening slots</option>
                </select>
            </div>
            @unless($ttDate)<input type="hidden" name="day" value="{{ $day }}">@endunless
            <div class="col-auto d-flex gap-1">
                <button class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1"></i>Apply</button>
                @if($ttDate || array_filter($filters))<a href="{{ route('timetable') }}" class="btn btn-light btn-sm"><i class="bi bi-x-lg"></i> Clear</a>@endif
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-1 mt-2 small">
            <span class="text-muted me-1">Date:</span>
            <a href="{{ $ttGo(['date' => today()->toDateString(), 'day' => null]) }}" class="period-pill {{ $ttDate?->isToday() ? 'active' : '' }}">Today</a>
            <a href="{{ $ttGo(['date' => today()->addDay()->toDateString(), 'day' => null]) }}" class="period-pill {{ $ttDate?->isTomorrow() ? 'active' : '' }}">Tomorrow</a>
            <span class="text-muted ms-2 me-1">or the weekly routine of:</span>
            @foreach(Days::ALL as $k => $v)
                <a href="{{ $ttGo(['day' => $k, 'date' => null]) }}" class="period-pill {{ $day === $k && ! $ttDate ? 'active' : '' }}">{{ substr($v, 0, 3) }}</a>
            @endforeach
            @if($ttMine && ! $ttDept)
                <a href="{{ $ttGo(['department_id' => $ttMine[0]]) }}" class="period-pill ms-2"><i class="bi bi-building"></i> My department</a>
            @endif
        </div>
    </div>
</form>

<div class="scope-banner mb-2 small" @if($ttDept) style="--dept: {{ $ttDept->color }}" @endif>
    @if($ttDept)<span class="dept-swatch" style="background:{{ $ttDept->color }}"></span>@endif
    <div class="flex-grow-1">
        @if($ttDate)
            <b>{{ $ttDate->format('l, d M Y') }}</b>{{ $semester && $parity ? ' · teaching week '.$semester->weekNumber($ttDate).' ('.$parity.')' : '' }}:
            the routine for that date, minus cancelled classes, plus approved bookings and exams.
            @if($semester && ! $semester->contains($ttDate)) <span class="text-danger">This date is outside {{ $semester->name }}, so no routine classes are shown.</span>@endif
        @else
            <b>Every {{ Days::name($day) }}</b> in the weekly routine (both odd- and even-week labs). Pick a date to see bookings, exams and cancellations.
        @endif
        @if($ttDept)
            Showing <b>{{ $ttDept->code }}</b>: its classes, in the rooms allocated to it and any other room it uses.
        @endif
    </div>
</div>

<div class="mb-2">@include('partials.dept-legend')</div>

@if($rooms->isEmpty())
    <div class="alert alert-info">No rooms to show.</div>
@else
<div class="tt-wrap shadow-sm">
    <table class="tt">
        <thead>
            <tr>
                <th class="room">Room</th>
                @foreach($slots as $s)
                    <th>{{ $s->label }}<br><small class="fw-normal opacity-75">{{ $s->range() }}</small></th>
                @endforeach
            </tr>
        </thead>
        <tbody>
        @foreach($rooms->groupBy('building') as $building => $list)
            <tr class="building-row"><th colspan="{{ $slots->count() + 1 }}">{{ \App\Support\RoomCode::BUILDINGS[$building] ?? $building }} · {{ $list->count() }} rooms</th></tr>
            @foreach($list as $room)
                @php($al = $allocations->get($room->id, collect()))
                <tr>
                    <th class="room">
                        <a href="{{ route('rooms.show', $room) }}" class="text-decoration-none text-dark">{{ $room->label() }}</a>{!! \App\Support\RoomOwners::tag($room->id) !!}
                        @if($room->type === 'lab')<i class="bi bi-pc-display text-secondary" title="{{ $room->lab_name }}"></i>@endif
                        <div class="fw-normal text-muted" style="font-size:.65rem">
                            @foreach($al as $a)
                                @if($a->department)<span class="alloc-dot" style="background:{{ $a->department->color }}" title="{{ ucfirst($a->shift) }}: {{ $a->department->code }}"></span>@endif
                            @endforeach
                            {{ $room->capacity ? $room->capacity.' seats' : '' }}
                        </div>
                    </th>
                    @foreach($slots as $s)
                        @php($items = $cells[$room->id][$s->id] ?? [])
                        @if(! $items)
                            <td class="free">
                                @foreach($off[$room->id][$s->id] ?? [] as $x)
                                    <div class="chip cancelled" title="Cancelled on this date · {{ $x->reasonLabel() }}{{ $x->note ? ' · '.$x->note : '' }}">
                                        <b>{{ $x->classSchedule->course_code }}</b> {{ $x->classSchedule->section }}
                                        <div class="meta">{{ $x->classSchedule->department->code }} · cancelled</div>
                                    </div>
                                @endforeach
                                @if($date && auth()->user()->canEditSchedules() && \App\Support\Hours::bookableOn($date, $s->end_time))
                                    <a href="{{ route('bookings.create', ['room_id' => $room->id, 'date' => $date->toDateString(), 'start_time' => substr($s->start_time,0,5), 'end_time' => substr($s->end_time,0,5)]) }}">+ book</a>
                                @endif
                            </td>
                        @else
                            <td>
                                @foreach($items as $it)
                                    @if($it['kind'] === 'class')
                                        @php($c = $it['item'])
                                        <div class="chip" style="background:{{ $c->department->color }};color:{{ $c->department->textColor() }}"
                                             title="{{ $c->department->name }} · {{ $c->title() }} · {{ $c->faculty }} · {{ $c->timeRange() }}{{ $c->week_pattern !== 'all' ? ' · '.$c->week_pattern.' weeks' : '' }}">
                                            <b>{{ $c->course_code }}</b> {{ $c->section }}
                                            <div class="meta">{{ $c->department->code }} · {{ $c->faculty }}{{ $c->week_pattern !== 'all' ? ' · '.ucfirst($c->week_pattern) : '' }}</div>
                                            @if($date && auth()->user()->canManageDepartment($c->department_id))
                                                <a class="chip-action" href="{{ route('cancellations.create', ['class_schedule_id' => $c->id, 'date' => $date->toDateString()]) }}" title="Cancel this class on {{ $date->format('d M') }}"><i class="bi bi-x-circle"></i></a>
                                            @endif
                                        </div>
                                    @elseif($it['kind'] === 'exam')
                                        @php($x = $it['item'])
                                        <div class="chip exam" title="{{ $x->typeLabel() }} exam · {{ $x->department->code }} {{ $x->course_code }} {{ $x->section }} · {{ $x->timeRange() }}">
                                            <b><i class="bi bi-pencil-square"></i> {{ $x->course_code }}</b> {{ $x->section }}
                                            <div class="meta">{{ $x->department->code }} · {{ $x->typeLabel() }}</div>
                                        </div>
                                    @else
                                        @php($b = $it['item'])
                                        <div class="chip booking" title="{{ $b->title }} · {{ $b->timeRange() }}">
                                            <b>{{ $b->department->code }}</b> {{ $b->purposeLabel() }}
                                            <div class="meta">{{ Str::limit($b->title, 22) }}</div>
                                        </div>
                                    @endif
                                @endforeach
                            </td>
                        @endif
                    @endforeach
                </tr>
            @endforeach
        @endforeach
        </tbody>
        <tfoot>
            @foreach(['classroom' => ['Free classrooms', 'text-success'], 'lab' => ['Free labs', 'text-secondary']] as $ft => [$fl, $fc])
                @continue($rooms->where('type', $ft === 'lab' ? '=' : '!=', 'lab')->isEmpty())
                <tr>
                    <th class="room bg-light">{{ $fl }}</th>
                    @foreach($slots as $s)
                        <th class="text-center bg-light {{ $fc }}">{{ $freeBySlot[$ft][$s->id] }} / {{ $rooms->where('type', $ft === 'lab' ? '=' : '!=', 'lab')->count() }}</th>
                    @endforeach
                </tr>
            @endforeach
        </tfoot>
    </table>
</div>
@endif
@endsection
