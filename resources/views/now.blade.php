@extends('layouts.app')
@section('title', 'Live now')
@section('content')
@php
    use App\Support\Days;
    use App\Support\Time;
    $buildingNames = \App\Support\RoomCode::BUILDINGS;
    $isNow = ! request()->filled('at');
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
    <div>
        <div class="eyebrow mb-1">@if($isNow)<span class="live-dot"></span> Live @else Snapshot @endif · {{ $semester?->name }}</div>
        <h3 class="page-title">{{ $at->format('l, d M Y') }} · {{ $at->format('g:i A') }}</h3>
        <div class="page-sub">
            {{ $slot ? $slot->label.' ('.$slot->range().')' : 'Between slots' }}
            @if($inSemester && $semester) · teaching week {{ $semester->weekNumber($at) }} ({{ $semester->weekParity($at) }}) @endif
            · {{ $classesToday }} classes today
        </div>
    </div>
    <form method="GET" class="d-flex gap-2 d-print-none">
        <input type="datetime-local" name="at" value="{{ $at->format('Y-m-d\TH:i') }}" class="form-control form-control-sm">
        <button class="btn btn-primary btn-sm">Go</button>
        @unless($isNow)<a href="{{ route('now') }}" class="btn btn-light btn-sm text-nowrap">Back to now</a>@endunless
    </form>
</div>

@if(! $inSemester)
    <div class="alert alert-info"><i class="bi bi-info-circle me-1"></i>This moment is outside the semester dates, so no routine classes run.</div>
@endif

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3"><div class="kpi"><span class="kpi-icon rose"><i class="bi bi-broadcast"></i></span>
        <div class="label">Classes running</div><div class="value">{{ $running->count() }}</div><div class="hint">{{ $bookingsNow->count() }} bookings in use too</div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi"><span class="kpi-icon green"><i class="bi bi-door-open"></i></span>
        <div class="label">Free now</div>
        <div class="kpi-split">
            <div><div class="value text-success">{{ $freeTotal }}</div><div class="hint"><i class="bi bi-easel me-1"></i>of {{ $roomTotal }} classrooms</div></div>
            @if($labTotal)<div class="lab"><div class="value">{{ $freeLabTotal }}</div><div class="hint"><i class="bi bi-pc-display me-1"></i>of {{ $labTotal }} labs</div></div>@endif
        </div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi"><span class="kpi-icon"><i class="bi bi-hourglass-split"></i></span>
        <div class="label">Starting next</div><div class="value">{{ $startingNext->count() }}</div><div class="hint">{{ $nextStart ? 'at '.Time::pretty($nextStart) : 'no more classes today' }}</div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi"><span class="kpi-icon amber"><i class="bi bi-calendar-x"></i></span>
        <div class="label">Cancelled today</div><div class="value">{{ $cancelledToday->count() }}</div><div class="hint">{{ $todayBookings->count() }} approved bookings today</div></div></div>
</div>

<div class="row g-3">
    <div class="col-xl-8">
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-broadcast me-1 text-danger"></i> Running now</span>
                <span class="d-flex flex-wrap gap-1">@foreach($byDept as $code => $n)<span class="badge text-bg-light border">{{ $code }} {{ $n }}</span>@endforeach</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>Room</th><th>Class</th><th>Teacher</th><th>Department</th><th>Time</th><th style="width:18%">Progress</th></tr></thead>
                    <tbody>
                    @forelse($running as $c)
                        @php $p = max(0, min(100, round((($at->hour * 60 + $at->minute) - $c->startMinutes()) / max(1, $c->durationMinutes()) * 100))); @endphp
                        <tr>
                            <td class="fw-semibold text-nowrap"><a href="{{ route('rooms.show', $c->room) }}">{{ $c->room?->label() }}</a></td>
                            <td>{{ $c->course_code }} <span class="text-muted">{{ $c->section }}</span></td>
                            <td>{{ $c->faculty }}</td>
                            <td>{!! $c->department->badge() !!}</td>
                            <td class="text-nowrap small">{{ $c->timeRange() }}</td>
                            <td><div class="bar-track"><div class="bar-fill" style="width:{{ $p }}%"></div></div><div class="small text-muted">{{ $p }}%</div></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4"><i class="bi bi-moon-stars me-1"></i>No class is running at this moment.</td></tr>
                    @endforelse
                    @foreach($bookingsNow as $b)
                        <tr class="table-light">
                            <td class="fw-semibold">{{ $b->room->label() }}</td>
                            <td colspan="2"><i class="bi bi-bookmark-check me-1"></i>{{ $b->title }}</td>
                            <td>{!! $b->department->badge() !!}</td>
                            <td class="small">{{ $b->timeRange() }}</td>
                            <td class="small text-muted">booking</td>
                        </tr>
                    @endforeach
                    @foreach($examsNow as $x)
                        <tr>
                            <td class="fw-semibold">{{ $x->room?->label() }}</td>
                            <td colspan="2"><span class="exam-badge me-1">Exam</span>{{ $x->course_code }} {{ $x->section }}</td>
                            <td>{!! $x->department->badge() !!}</td>
                            <td class="small">{{ $x->timeRange() }}</td>
                            <td class="small text-muted">{{ $x->typeLabel() }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if($startingNext->isNotEmpty())
            <div class="card mb-3">
                <div class="card-header"><i class="bi bi-hourglass-split me-1 text-primary"></i> Starting next at {{ Time::pretty($nextStart) }}</div>
                <div class="card-body d-flex flex-wrap gap-2">
                    @foreach($startingNext as $c)
                        <span class="next-pill" style="--c: {{ $c->department->color }}"><b>{{ $c->room?->label() }}</b> {{ $c->course_code }} {{ $c->section }} · {{ $c->faculty }}</span>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    <div class="col-xl-4">
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-door-open me-1 text-success"></i> Free classrooms right now <span class="badge bg-success-subtle text-success-emphasis ms-1">{{ $freeTotal }}</span></span>
                <a href="{{ route('find-room', ['date' => $at->toDateString(), 'start_time' => $at->format('H:i'), 'end_time' => $at->copy()->addMinutes(80)->format('H:i'), 'type' => 'classroom']) }}" class="small fw-normal">Find &amp; book</a>
            </div>
            <div class="card-body">
                <div class="legend-row mb-2">
                    <span><span class="room-pill mb-0">101</span> free classroom</span>
                    <span class="text-muted">· click to open the room</span>
                </div>
                @forelse($freeByBuilding as $b => $list)
                    <div class="small fw-semibold text-muted mb-1">{{ $buildingNames[$b] ?? $b }} · {{ $list->count() }}</div>
                    <div class="mb-3">@foreach($list->sortBy('number') as $r)<a href="{{ route('rooms.show', $r) }}" class="room-pill">{{ $r->number }}</a>@endforeach</div>
                @empty
                    <div class="text-muted small">Every classroom is in use.</div>
                @endforelse
            </div>
        </div>
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-pc-display me-1" style="color:#7c3aed"></i> Free labs right now <span class="badge bg-light text-dark border ms-1">{{ $freeLabTotal }} of {{ $labTotal }}</span></span>
                <a href="{{ route('find-room', ['date' => $at->toDateString(), 'start_time' => $at->format('H:i'), 'end_time' => $at->copy()->addMinutes(80)->format('H:i'), 'type' => 'lab']) }}" class="small fw-normal">Find a lab</a>
            </div>
            <div class="card-body">
                <div class="legend-row mb-2">
                    <span><span class="room-pill lab mb-0">101</span> free lab</span>
                    <span class="text-muted">· shown apart from classrooms</span>
                </div>
                @forelse($freeLabsByBuilding as $b => $list)
                    <div class="small fw-semibold text-muted mb-1">{{ $buildingNames[$b] ?? $b }} · {{ $list->count() }}</div>
                    <div class="mb-3">@foreach($list->sortBy('number') as $r)<a href="{{ route('rooms.show', $r) }}" class="room-pill lab" title="{{ $r->lab_name }}">{{ $r->number }}</a>@endforeach</div>
                @empty
                    <div class="text-muted small">Every lab is in use.</div>
                @endforelse
            </div>
        </div>
        @if($todayExams->isNotEmpty())
            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between"><span><i class="bi bi-journal-text me-1 text-warning"></i> Exams today</span><a href="{{ route('exams.index', ['from' => $at->toDateString(), 'to' => $at->toDateString()]) }}" class="small">All</a></div>
                <div class="list-group list-group-flush">
                    @foreach($todayExams as $x)
                        <div class="list-group-item small">
                            <b>{{ $x->course_code }}</b> {{ $x->section }} · {{ $x->room?->label() }} · {{ $x->timeRange() }}
                            <div class="text-muted">{{ $x->department->code }} · {{ $x->typeLabel() }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
        <div class="card">
            <div class="card-header"><i class="bi bi-calendar-x me-1 text-danger"></i> Cancelled today</div>
            <div class="list-group list-group-flush">
                @forelse($cancelledToday as $x)
                    <div class="list-group-item small">
                        <b>{{ $x->classSchedule?->course_code }}</b> {{ $x->classSchedule?->section }} · {{ $x->room?->label() }} · {{ $x->classSchedule?->timeRange() }}
                        <div class="text-muted">{{ $x->classSchedule?->department?->code }} · {{ $x->reasonLabel() }}</div>
                    </div>
                @empty
                    <div class="list-group-item small text-muted">No cancellations today.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@if($isNow)
    @push('scripts')<script>setTimeout(() => location.reload(), 60000);</script>@endpush
@endif
<div class="card mt-3"><div class="card-body py-2">
    @include('partials.legend', ['items' => [
        [['html' => '<span class="badge" style="background:#64748b;color:#fff">CODE</span>'], 'department running the class'],
        [['html' => '<span class="next-pill" style="--c:#2563eb">left edge</span>'], 'starting next: edge colour = department'],
        [['class' => 'cap-used'], 'progress bar: share of the class already over'],
        [['html' => '<span class="exam-badge px-1 rounded">Exam</span>'], 'exam'],
        [['style' => 'background:#f8f9fa'], 'grey row = room booking'],
        [['html' => '<span class="room-pill">101</span>'], 'free classroom'],
        [['html' => '<span class="room-pill lab">101</span>'], 'free lab'],
    ]])
</div></div>
@endsection
