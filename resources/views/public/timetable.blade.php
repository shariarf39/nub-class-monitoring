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

<form class="card mb-2 d-print-none" method="GET">
    <div class="card-body py-2 row g-2 align-items-end">
        <div class="col-auto">
            <label class="form-label small mb-0">Day</label>
            <div class="btn-group btn-group-sm" role="group">
                @foreach(Days::ALL as $k => $v)
                    <a href="{{ request()->fullUrlWithQuery(['day' => $k, 'date' => null]) }}" class="btn {{ $day === $k && ! $date ? 'btn-primary' : 'btn-outline-primary' }}">{{ substr($v,0,3) }}</a>
                @endforeach
            </div>
        </div>
        <div class="col-auto">
            <label class="form-label small mb-0">or a date (includes bookings)</label>
            <input type="date" name="date" value="{{ $date?->toDateString() }}" class="form-control form-control-sm" onchange="this.form.submit()">
        </div>
        <input type="hidden" name="day" value="{{ $day }}">
        @include('partials.filters')
        <div class="col-auto">
            <label class="form-label small mb-0">Department</label>
            <select name="department_id" class="form-select form-select-sm">
                <option value="">All departments</option>
                @foreach($departments as $d)<option value="{{ $d->id }}" @selected($filters['department_id'] === $d->id)>{{ $d->code }}</option>@endforeach
            </select>
        </div>
        <div class="col-auto">
            <label class="form-label small mb-0">Shift</label>
            <select name="shift" class="form-select form-select-sm">
                <option value="">Day + evening</option>
                <option value="day" @selected($filters['shift']==='day')>Day slots</option>
                <option value="evening" @selected($filters['shift']==='evening')>Evening slots</option>
            </select>
        </div>
        <div class="col-auto"><button class="btn btn-primary btn-sm">Apply</button></div>
    </div>
</form>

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
                                @if($date && auth()->user()->canEditSchedules())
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
            <tr>
                <th class="room bg-light">Free rooms</th>
                @foreach($slots as $s)
                    <th class="text-center bg-light text-success">{{ $freeBySlot[$s->id] }} / {{ $rooms->count() }}</th>
                @endforeach
            </tr>
        </tfoot>
    </table>
</div>
@endif
@endsection
