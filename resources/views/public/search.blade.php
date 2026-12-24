@extends('layouts.app')
@section('title', 'Find a free room')
@section('content')
@use(App\Support\Days)
@use(App\Support\Time)
<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="page-title"><i class="bi bi-search text-primary"></i> Find a free classroom</h3>
        <div class="page-sub">Which rooms are empty at a given time? Results use the {{ $semester?->name ?? '—' }} routine{{ $date ? ' and approved bookings for that date' : '' }}.</div>
    </div>
    <div class="text-end small text-muted">
        @if($date && $weekNo)
            {{ $date->format('l, d M Y') }} · Teaching week {{ $weekNo }} ({{ $parity }})
        @endif
    </div>
</div>

<form class="card mb-3" method="GET">
    <div class="card-body row g-2 align-items-end">
        <div class="col-auto">
            <label class="form-label small mb-0">Search by</label>
            <select name="mode" class="form-select form-select-sm" onchange="document.getElementById('byDate').classList.toggle('d-none', this.value!=='date');document.getElementById('byDay').classList.toggle('d-none', this.value==='date')">
                <option value="date" @selected($mode==='date')>Date</option>
                <option value="weekday" @selected($mode==='weekday')>Weekday (routine)</option>
            </select>
        </div>
        <div class="col-auto {{ $mode==='date' ? '' : 'd-none' }}" id="byDate">
            <label class="form-label small mb-0">Date</label>
            <input type="date" name="date" value="{{ ($date ?? today())->toDateString() }}" class="form-control form-control-sm">
        </div>
        <div class="col-auto {{ $mode==='date' ? 'd-none' : '' }}" id="byDay">
            <label class="form-label small mb-0">Day</label>
            <select name="day" class="form-select form-select-sm">
                @foreach(Days::ALL as $k => $v)<option value="{{ $k }}" @selected($day===$k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="col-auto">
            <label class="form-label small mb-0">Time slot</label>
            <select name="slot" class="form-select form-select-sm">
                <option value="">Custom time →</option>
                @foreach($slots as $s)<option value="{{ $s->id }}" @selected($slot?->id === $s->id)>{{ $s->label }} ({{ $s->range() }})</option>@endforeach
            </select>
        </div>
        <div class="col-auto">
            <label class="form-label small mb-0">From</label>
            <input type="time" name="start_time" value="{{ substr($start,0,5) }}" class="form-control form-control-sm">
        </div>
        <div class="col-auto">
            <label class="form-label small mb-0">To</label>
            <input type="time" name="end_time" value="{{ substr($end,0,5) }}" class="form-control form-control-sm">
        </div>
        @include('partials.filters')
        <div class="col-auto">
            <label class="form-label small mb-0">Min. seats</label>
            <input type="number" name="min_capacity" min="1" value="{{ $filters['min_capacity'] }}" class="form-control form-control-sm" style="width:90px">
        </div>
        <div class="col-auto"><button class="btn btn-primary btn-sm"><i class="bi bi-search"></i> Search</button></div>
    </div>
</form>

@if(! $semester)
    <div class="alert alert-warning">No semester has been created yet.</div>
@else
    @if($outside)
        <div class="alert alert-warning">The selected date is outside {{ $semester->name }} ({{ $semester->start_date->format('d M') }} – {{ $semester->end_date->format('d M Y') }}).</div>
    @endif

    @php
        // free classrooms and free labs are shown apart; a room-type filter shows only that type
        $freeGroups = [
            'classroom' => ['Free classrooms', 'bi-door-open text-success', $free->where('type', '!=', 'lab')],
            'lab' => ['Free labs', 'bi-pc-display', $free->where('type', 'lab')],
        ];
        $freeClass = $freeGroups['classroom'][2];
        $freeLab = $freeGroups['lab'][2];
        $showTypes = $filters['type'] === 'lab' ? ['lab'] : ($filters['type'] === 'classroom' ? ['classroom'] : ['classroom', 'lab']);
        $typeStats = [];
        foreach ($showTypes as $t) {
            $f = $freeGroups[$t][2];
            $b = $busy->filter(fn ($r) => ($r->type === 'lab') === ($t === 'lab'));
            $typeStats[$t] = [
                'name' => $t === 'lab' ? 'Labs' : 'Classrooms', 'one' => $t === 'lab' ? 'lab' : 'classroom',
                'icon' => $t === 'lab' ? 'bi-pc-display' : 'bi-easel', 'free' => $f, 'busy' => $b->count(), 'total' => $f->count() + $b->count(),
                'partly' => $b->filter(fn ($r) => ($r->freeMinutes ?? 0) > 0)->sortByDesc('freeMinutes')->values(),
            ];
        }
        $hm = fn (int $m) => $m < 60 ? $m.'m' : intdiv($m, 60).'h'.($m % 60 ? ' '.str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT).'m' : '');
        $span = Time::toMinutes($end) - Time::toMinutes($start);
        $long = $span > 90;
    @endphp
    <div class="row g-3 mb-3">
        @foreach($typeStats as $t => $st)
            <div class="{{ count($typeStats) > 1 ? 'col-lg-6' : 'col-12' }}">
                <div class="type-panel {{ $t }} h-100">
                    <div class="type-panel-head"><i class="bi {{ $st['icon'] }} me-1"></i>{{ $st['name'] }} <span class="text-muted fw-normal">· {{ Days::name($day) }}, {{ Time::range($start, $end) }}</span></div>
                    <div class="row g-2">
                        <div class="{{ count($typeStats) > 1 ? 'col-6 col-md-3' : 'col-6 col-md-3' }}"><div class="mini-stat"><div class="label">Free</div><div class="value text-success">{{ $st['free']->count() }}</div><div class="hint">of {{ $st['total'] }} {{ Str::plural($st['one'], $st['total']) }}</div></div></div>
                        <div class="col-6 col-md-3"><div class="mini-stat"><div class="label">In use</div><div class="value text-danger">{{ $st['busy'] }}</div><div class="hint">class or booking{{ $st['partly']->count() ? ' · '.$st['partly']->count().' free part of the time' : '' }}</div></div></div>
                        <div class="col-6 col-md-3"><div class="mini-stat"><div class="label">Free seats</div><div class="value">{{ number_format($st['free']->sum('capacity')) }}</div><div class="hint">in free {{ Str::plural($st['one']) }}</div></div></div>
                        <div class="col-6 col-md-3"><div class="mini-stat"><div class="label">By building</div>
                            <div class="mt-1">@forelse($st['free']->groupBy('building') as $b => $list)<span class="badge bg-light text-dark border me-1 mb-1">{{ $b }}: {{ $list->count() }}</span>@empty<span class="hint">none free</span>@endforelse</div></div></div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    @if($perSlot)
    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between flex-wrap gap-2"><span><i class="bi bi-grid-3x3-gap me-1"></i>Free in each slot of {{ Time::range($start, $end) }}</span>
            <a class="small" href="{{ route('reports.free', array_filter(['date' => $date?->toDateString(), 'day' => $date ? null : $day, 'building' => $filters['building'], 'type' => $filters['type']])) }}">Room lists per slot →</a></div>
        <div class="card-body py-2">
            <div class="d-flex flex-wrap gap-2">
                @foreach($perSlot as $ps)
                    <div class="border rounded px-2 py-1 bg-white small">
                        <div class="fw-semibold">{{ $ps['slot']->label }} <span class="text-muted fw-normal">{{ Time::range($ps['slot']->start_time, $ps['slot']->end_time) }}</span></div>
                        @if($filters['type'] !== 'lab')<span class="text-success fw-semibold">{{ $ps['classrooms'] }}</span> classrooms @endif
                        @if(! $filters['type'])<span class="text-muted">·</span>@endif
                        @if($filters['type'] !== 'classroom')<span class="fw-semibold" style="color:#7c3aed">{{ $ps['labs'] }}</span> labs @endif
                    </div>
                @endforeach
            </div>
            <div class="text-muted small mt-2">A room counted here is free for that slot only. Free for the whole {{ Time::range($start, $end) }}: {{ collect([$filters['type'] !== 'lab' ? $free->where('type', '!=', 'lab')->count().' classrooms' : null, $filters['type'] !== 'classroom' ? $free->where('type', 'lab')->count().' labs' : null])->filter()->implode(', ') }}.
                The slot report may show one more room where a class runs a few minutes into the slot; there it shows from when the room is free.</div>
        </div>
    </div>
    @endif

    @if($long && collect($typeStats)->contains(fn ($st) => $st['partly']->isNotEmpty()))
    <div class="alert alert-light border small mb-3"><i class="bi bi-info-circle text-primary me-1"></i>
        <strong>Free</strong> means empty for the whole {{ Time::range($start, $end) }}. Over a long time most rooms have a class at some point, so few are free all through.
        The rooms below are <strong>free for part of the time</strong> (gaps of 30 minutes or more).
    </div>
    <div class="row g-3 mb-3">
        @foreach($typeStats as $t => $st)
            @continue($st['partly']->isEmpty())
            <div class="{{ count($typeStats) > 1 ? 'col-lg-6' : 'col-12' }}">
                <div class="card h-100">
                    <div class="card-header d-flex justify-content-between"><span><i class="bi bi-hourglass-split me-1 text-warning"></i> {{ $st['name'] }} free part of the time</span>
                        <span class="small text-muted fw-normal">{{ $st['partly']->count() }} · most free time first</span></div>
                    <div class="card-body p-0" style="max-height:420px;overflow:auto">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light" style="position:sticky;top:0"><tr><th>Room</th><th class="text-end">Seats</th><th class="text-end">Free</th><th>Free from – to</th></tr></thead>
                            <tbody>
                            @foreach($st['partly'] as $room)
                                <tr>
                                    <td class="fw-semibold text-nowrap"><a href="{{ route('rooms.show', $room) }}" class="text-decoration-none">{{ $room->label() }}</a></td>
                                    <td class="text-end">{{ $room->capacity ?? '—' }}</td>
                                    <td class="text-end text-nowrap"><strong>{{ $hm($room->freeMinutes) }}</strong> <span class="text-muted small">of {{ $hm($span) }}</span></td>
                                    <td class="small">@foreach($room->freeGaps as [$gs, $ge])<span class="badge text-bg-light border me-1 mb-1">{{ Time::range(Time::fromMinutes($gs), Time::fromMinutes($ge)) }}</span>@endforeach</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    @endif

    <div class="card mb-3"><div class="card-body py-2">
        @include('partials.legend', ['items' => [
            ...($filters['type'] !== 'lab' ? [[['style' => 'background:#16a34a'], 'green edge = classroom']] : []),
            ...($filters['type'] !== 'classroom' ? [[['style' => 'background:#7c3aed'], 'purple edge = lab']] : []),
            [['html' => '<span class="badge" style="background:#64748b;color:#fff">CODE</span>'], 'department the room is allocated to (moon = evening shift); beside a busy room, the department using it'],
            [['html' => '<span class="badge text-bg-warning">Exam</span>'], 'exam in the room'],
            [['html' => '<span class="badge bg-dark">Booked</span>'], 'approved room booking'],
            [['html' => '<span class="badge bg-warning text-dark">1 request</span>'], 'booking request waiting for approval'],
        ]])
    </div></div>
    <div class="row g-3">
        <div class="col-lg-8">
            @foreach($freeGroups as $gType => [$gTitle, $gIcon, $gRooms])
            @continue(! in_array($gType, $showTypes, true))
            <div class="card {{ $loop->first || $filters['type'] === 'lab' ? '' : 'mt-3' }}">
                <div class="card-header d-flex justify-content-between"><span><i class="bi {{ $gIcon }}" @if($gType === 'lab') style="color:#7c3aed" @endif></i> {{ $gTitle }} <span class="badge {{ $gType === 'lab' ? 'bg-light text-dark border' : 'bg-success' }}">{{ $gRooms->count() }}</span></span>
                    @if($loop->first || $filters['type'] === 'lab')<a class="small" href="{{ route('reports.free', array_filter(['date' => $date?->toDateString(), 'day' => $date ? null : $day, 'building' => $filters['building'], 'type' => $filters['type']])) }}">Full-day free-slot report →</a>@endif</div>
                <div class="card-body">
                    @forelse($gRooms->groupBy('building') as $building => $rooms)
                        <h6 class="text-muted mt-2">{{ \App\Support\RoomCode::BUILDINGS[$building] ?? $building }} <span class="badge {{ $gType === 'lab' ? 'bg-secondary' : 'bg-success' }}">{{ $rooms->count() }}</span></h6>
                        <div class="row g-2 mb-2">
                            @foreach($rooms as $room)
                                <div class="col-6 col-md-4 col-xl-3">
                                    <div class="border rounded p-2 bg-white room-card {{ $room->type === 'lab' ? 'lab' : '' }} h-100">
                                        <div class="d-flex justify-content-between">
                                            <a href="{{ route('rooms.show', $room) }}" class="fw-bold text-decoration-none">{{ $room->label() }}</a>
                                            <span class="text-muted small"><i class="bi bi-people"></i> {{ $room->capacity ?? '?' }}</span>
                                        </div>
                                        <div class="small text-muted text-truncate">{{ $room->type === 'lab' ? ($room->lab_name ?: 'Lab') : 'Classroom' }}</div>
                                        <div class="small">
                                            {!! \App\Support\RoomOwners::tag($room->id) !!}
                                            @if($room->pendingRequests)<span class="badge bg-warning text-dark" title="Pending booking requests">{{ $room->pendingRequests }} request</span>@endif
                                        </div>
                                        @auth
                                            @if(auth()->user()->canEditSchedules() && $date && \App\Support\Hours::bookableOn($date, $end))
                                                <a class="btn btn-outline-success btn-sm py-0 mt-1 w-100" href="{{ route('bookings.create', ['room_id' => $room->id, 'date' => $date->toDateString(), 'start_time' => substr($start,0,5), 'end_time' => substr($end,0,5)]) }}"><i class="bi bi-bookmark-plus"></i> Book</a>
                                            @endif
                                        @endauth
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @empty
                        <div class="text-muted">{{ $gType === 'lab' ? 'No free lab matches the filters.' : 'No free classroom matches the filters.' }}</div>
                    @endforelse
                </div>
            </div>
            @endforeach
        </div>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><i class="bi bi-door-closed text-danger"></i> Rooms in use</div>
                <div class="card-body p-0" style="max-height:70vh;overflow:auto">
                    <table class="table table-sm mb-0">
                        @foreach($busy as $room)
                            <tr>
                                <td class="fw-semibold"><a href="{{ route('rooms.show', $room) }}" class="text-decoration-none">{{ $room->label() }}</a>{!! \App\Support\RoomOwners::tag($room->id) !!}</td>
                                <td>
                                    @foreach($room->occupiedBy as $c)
                                        <div><span class="badge" style="background:{{ $c->department->color }};color:{{ $c->department->textColor() }}">{{ $c->department->code }}</span>
                                            {{ $c->title() }} <span class="text-muted">{{ $c->faculty }} · {{ Time::pretty($c->start_time) }}–{{ Time::pretty($c->end_time) }}</span></div>
                                    @endforeach
                                    @foreach($room->examBy ?? [] as $x)
                                        <div><span class="badge text-bg-warning">Exam</span> {{ $x->department->code }} — {{ $x->course_code }} {{ $x->section }} <span class="text-muted">{{ $x->timeRange() }}</span></div>
                                    @endforeach
                                    @foreach($room->bookedBy as $b)
                                        <div><span class="badge bg-dark">Booked</span> {{ $b->department->code }} — {{ $b->purposeLabel() }} <span class="text-muted">{{ $b->timeRange() }}</span></div>
                                    @endforeach
                                </td>
                            </tr>
                        @endforeach
                    </table>
                </div>
            </div>
        </div>
    </div>
@endif
@endsection
