{{-- Merged routine of every program for one day: rooms down the side, slots across. --}}
@php
    $mIdle = $master['total'] - $master['used'];
    $mPct = $master['total'] ? round($master['used'] / $master['total'] * 100, 1) : 0;
    $mByBuilding = $master['rooms']->groupBy('building');
    $mBuildingName = ['MB' => 'Main Building (MB)', 'TB' => 'Textile Building (TB)', 'BASEMENT' => 'Basement'];
@endphp
<div class="row g-3 mb-3">
    <div class="col-6 col-md-3"><div class="mini-stat"><div class="label">Classes on {{ \App\Support\Days::name($state['day']) }}</div><div class="value">{{ $classes->count() }}</div></div></div>
    <div class="col-6 col-md-3"><div class="mini-stat"><div class="label">Academic Programs teaching</div><div class="value">{{ $master['departments']->count() }}</div></div></div>
    <div class="col-6 col-md-3"><div class="mini-stat"><div class="label">Room-slots used</div><div class="value">{{ number_format($master['used']) }} <small class="text-muted fs-6">/ {{ number_format($master['total']) }}</small></div></div></div>
    <div class="col-6 col-md-3"><div class="mini-stat"><div class="label">Idle room-slots</div><div class="value">{{ number_format($mIdle) }} <small class="text-muted fs-6">{{ round(100 - $mPct, 1) }}%</small></div></div></div>
</div>

<div class="card mb-2">
    <div class="card-body py-2">
        <div class="legend-row">
            <span class="lg-title">Colour key:</span>
            @foreach($master['departments'] as $d)
                <span><i class="lg-sw" style="background: {{ $d->color }}"></i>{{ $d->code }}</span>
            @endforeach
            <span><i class="lg-sw master-idle-sw"></i>Idle: room free</span>
            <span><i class="lg-sw outline"></i>Clash: 2+ classes in one room</span>
            <span><span class="owner-tag" style="background:#64748b;color:#fff">CODE</span> room allocated to that program · <i class="bi bi-moon-stars-fill"></i> = evening shift</span>
        </div>
    </div>
</div>

@include('routine._traffic-key')
<div class="card">
    <div class="table-responsive master-wrap">
        <table class="table week-grid master-grid mb-0">
            <thead>
            <tr>
                <th class="day-col">Room</th>
                @foreach($slots as $s)<th class="slot-th traffic-{{ $traffic[$s->id]['level'] ?? 'none' }}" title="{{ $traffic[$s->id]['n'] ?? 0 }} {{ Str::plural('class', $traffic[$s->id]['n'] ?? 0) }} in this slot">{{ $s->label }}<small>{{ $s->range() }}</small>@if(! empty($traffic[$s->id]['n']))<span class="traffic-n">{{ $traffic[$s->id]['n'] }} {{ Str::plural('class', $traffic[$s->id]['n']) }}</span>@endif</th>@endforeach
            </tr>
            </thead>
            <tbody>
            @foreach($mByBuilding as $building => $rooms)
                <tr class="group-row"><th colspan="{{ $slots->count() + 1 }}">{{ $mBuildingName[$building] ?? $building }} <span class="fw-normal text-muted">· {{ $rooms->count() }} rooms</span></th></tr>
                @foreach($rooms as $room)
                    <tr>
                        <th class="day-col">
                            <a href="{{ route('routine', ['view' => 'room', 'room_id' => $room->id]) }}" class="text-body">{{ $room->label() }}</a>
                            @if($room->type === 'lab')<span class="badge text-bg-light border ms-1">lab</span>@endif
                            <div class="small text-muted fw-normal" title="Seats"><i class="bi bi-people"></i> {{ $room->capacity ? $room->capacity.' seats' : 'seats not set' }}</div>
                            <div>{!! \App\Support\RoomOwners::tag($room->id) !!}</div>
                        </th>
                        @foreach($slots as $s)
                            @php
                                $items = $master['cells'][$room->id][$s->id] ?? [];
                                $spillHere = $master['spill'][$room->id][$s->id] ?? [];
                                $real = collect($items)->reject(fn ($c) => isset($spillHere[$c->id]))->count();
                            @endphp
                            <td class="{{ ! $items ? 'idle' : '' }} {{ $real > 1 ? 'clash' : '' }}">
                                @foreach($items as $c)
                                    @php $cont = isset($spillHere[$c->id]); @endphp
                                    <div class="wk-chip {{ $cont ? 'spill' : '' }}" style="--c: {{ $c->department->color }}" title="{{ $c->department->code }} · {{ $c->course_code }} {{ $c->section }} · {{ $c->faculty }} · {{ $c->timeRange() }}{{ $c->week_pattern !== 'all' ? ' · '.$c->week_pattern.' weeks' : '' }}">
                                        <div class="d-flex justify-content-between gap-1"><b>{{ $c->course_code }}</b><span class="sec">{{ $c->department->code }}</span></div>
                                        <div class="sub">{{ implode(' · ', array_filter([$c->section, $c->faculty])) }}</div>
                                        @if($cont)
                                            <div class="sub"><i class="bi bi-arrow-return-right"></i> continued, until {{ \App\Support\Time::pretty($c->end_time) }}</div>
                                        @elseif(\App\Support\Time::pretty($c->start_time) !== \App\Support\Time::pretty($s->start_time) || $c->week_pattern !== 'all')
                                            <div class="sub">{{ $c->timeRange() }}{{ $c->week_pattern !== 'all' ? ' · '.ucfirst($c->week_pattern) : '' }}</div>
                                        @endif
                                    </div>
                                @endforeach
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="card-footer small text-muted">
        Every active room is listed, so empty (hatched) cells are idle capacity. A class longer than one slot appears in every slot it covers; a faded "continued" chip runs only a few minutes into that slot and is not counted as using it.
        Download <b>Excel</b> above for the whole week: one sheet per day plus a colour key and the full merged list.
    </div>
</div>
