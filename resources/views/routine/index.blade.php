@extends('layouts.app')
@section('title', 'Routine viewer')
@section('content')
@php
    use App\Support\Days;
    $v = $state['view'];
    $dept = $state['department'];
    $q = fn (array $extra = []) => route('routine', array_filter(array_merge(request()->query(), $extra), fn ($x) => $x !== null && $x !== ''));
    $today = Days::fromDate(today());
    $needsPick = ($v === 'section' && ! $state['section']) || ($v === 'faculty' && ! $state['faculty']) || ($v === 'course' && ! $state['course']) || ($v === 'room' && ! $state['room']);
    $u = auth()->user();
    $addDept = $v === 'master' ? null : (in_array($v, ['room'], true) ? ($u->managedDepartmentIds()[0] ?? null) : $dept?->id);
    $canAdd = $u->canEditSchedules() && $addDept && $u->canManageDepartment($addDept);
    $addBase = array_filter([
        'department_id' => $addDept,
        'section' => $v === 'section' ? $state['section'] : null,
        'faculty' => $v === 'faculty' ? $state['faculty'] : null,
        'course_code' => $v === 'course' ? $state['course'] : null,
        'room_id' => $v === 'room' ? $state['room']?->id : null,
    ]);
    $chipLine = function ($c) use ($v) {
        $sub = [];
        if ($v !== 'faculty' && $c->faculty) $sub[] = $c->faculty;
        if ($v !== 'room') $sub[] = $c->room?->label();
        if (in_array($v, ['room', 'course', 'day'], true)) $sub[] = $c->department->code;
        return implode(' · ', array_filter($sub));
    };
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
        <div class="eyebrow mb-1">{{ $semester?->name }} · Routine viewer</div>
        <h3 class="page-title">{{ $title }}</h3>
        <div class="page-sub">{{ $v === 'master' ? 'Every department\'s classes merged into one routine: each room, each slot, for the chosen day.' : 'See the routine by department, section, teacher, room, course or day, or every department together.' }}</div>
    </div>
    <div class="d-flex gap-2 d-print-none">
        <div class="btn-group btn-group-sm">
            <a href="{{ $q(['layout' => 'grid']) }}" class="btn {{ $state['layout'] === 'grid' ? 'btn-primary' : 'btn-light' }}"><i class="bi bi-grid-3x3 me-1"></i>Weekly grid</a>
            <a href="{{ $q(['layout' => 'list']) }}" class="btn {{ $state['layout'] === 'list' ? 'btn-primary' : 'btn-light' }}"><i class="bi bi-list-ul me-1"></i>List</a>
        </div>
        @if($canAdd)
            <a href="{{ route('schedules.create', $addBase) }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Add classes</a>
        @endif
        @unless($needsPick)
            <a href="{{ route('routine.export', request()->query()) }}" class="btn btn-light btn-sm"><i class="bi bi-file-earmark-excel me-1 text-success"></i>Excel</a>
            <button onclick="window.print()" class="btn btn-light btn-sm"><i class="bi bi-printer me-1"></i>Print</button>
        @endunless
    </div>
</div>

<div class="view-tabs mb-3 d-print-none">
    @foreach($views as $key => [$label, $icon])
        <a href="{{ route('routine', array_filter(['view' => $key, 'department_id' => $dept?->id, 'layout' => $state['layout'] === 'list' ? 'list' : null])) }}" class="{{ $v === $key ? 'active' : '' }}"><i class="bi bi-{{ $icon }}"></i>{{ $label }}</a>
    @endforeach
</div>

<form method="GET" class="card mb-3 d-print-none">
    <input type="hidden" name="view" value="{{ $v }}">
    <input type="hidden" name="layout" value="{{ $state['layout'] }}">
    @if($v === 'master')<input type="hidden" name="day" value="{{ $state['day'] }}">@endif{{-- a clicked day button comes later and wins --}}
    <div class="card-body py-3">
        <div class="row g-2 align-items-end">
            @if($v !== 'room' && $v !== 'master')
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label">Department</label>
                    <select name="department_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        @foreach($departments as $d)<option value="{{ $d->id }}" @selected($dept?->id === $d->id)>{{ $d->code }} — {{ $d->name }}</option>@endforeach
                    </select>
                </div>
            @endif
            @if($v === 'section')
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label">Section</label>
                    <select name="section" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">Choose a section…</option>
                        @foreach($sections as $s)<option value="{{ $s }}" @selected($state['section'] === strtoupper($s))>{{ $s }}</option>@endforeach
                    </select>
                </div>
            @elseif($v === 'faculty')
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label">Teacher (initials)</label>
                    <input name="faculty" list="facultyList" value="{{ $state['faculty'] }}" class="form-control form-control-sm text-uppercase" placeholder="e.g. TAS">
                    <datalist id="facultyList">@foreach($faculties as $f)<option value="{{ $f }}">@endforeach</datalist>
                </div>
            @elseif($v === 'course')
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label">Course code</label>
                    <input name="course" list="courseList" value="{{ $state['course'] }}" class="form-control form-control-sm text-uppercase" placeholder="e.g. CSE 1101">
                    <datalist id="courseList">@foreach($courses as $c)<option value="{{ $c }}">@endforeach</datalist>
                </div>
            @elseif($v === 'room')
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label">Room</label>
                    <select name="room_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">Choose a room…</option>
                        @foreach($rooms as $r)<option value="{{ $r->id }}" @selected($state['room']?->id === $r->id)>{{ $r->label() }}{{ $r->type === 'lab' ? ' · '.($r->lab_name ?: 'lab') : '' }}</option>@endforeach
                    </select>
                </div>
            @elseif($v === 'day' || $v === 'master')
                <div class="col-auto">
                    <label class="form-label d-block">Day</label>
                    <div class="btn-group btn-group-sm">
                        @foreach(Days::codes() as $d)
                            <button name="day" value="{{ $d }}" class="btn {{ $state['day'] === $d ? 'btn-primary' : 'btn-outline-primary' }}">{{ Days::short($d) }}</button>
                        @endforeach
                    </div>
                </div>
            @endif
            @if($v === 'master')
                <div class="col-auto">
                    <label class="form-label">Building</label>
                    <select name="building" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">All buildings</option>
                        @foreach($buildings as $bk => $bl)<option value="{{ $bk }}" @selected($state['building'] === $bk)>{{ $bl }}</option>@endforeach
                    </select>
                </div>
            @endif
            @if(in_array($v, ['course', 'day'], true))
                <div class="col-auto">
                    <div class="form-check mb-1">
                        <input class="form-check-input" type="checkbox" name="all_departments" value="1" id="allDept" @checked($state['all_departments']) onchange="this.form.submit()">
                        <label class="form-check-label small" for="allDept">All departments</label>
                    </div>
                </div>
            @endif
            @if(in_array($v, ['faculty', 'course'], true))
                <div class="col-auto"><button class="btn btn-primary btn-sm">Show</button></div>
            @endif
        </div>

        @if($v === 'section' && $sections->isNotEmpty())
            <div class="pick-pills mt-3">
                @foreach($sections as $s)<a href="{{ $q(['section' => $s]) }}" class="{{ $state['section'] === strtoupper($s) ? 'active' : '' }}">{{ $s }}</a>@endforeach
            </div>
        @elseif($v === 'faculty' && $faculties->isNotEmpty())
            <div class="pick-pills mt-3">
                @foreach($faculties as $f)<a href="{{ $q(['faculty' => $f]) }}" class="{{ $state['faculty'] === strtoupper($f) ? 'active' : '' }}">{{ $f }}</a>@endforeach
            </div>
        @endif
    </div>
</form>

@if($needsPick)
    <div class="card"><div class="card-body text-center text-muted py-5">
        <i class="bi bi-hand-index fs-2 d-block mb-2"></i>
        Choose a {{ ['section' => 'section', 'faculty' => 'teacher', 'course' => 'course', 'room' => 'room'][$v] }} above to see its weekly routine.
    </div></div>
@else
    @unless($master)
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-4 col-xl-2"><div class="mini-stat"><div class="label">Classes / week</div><div class="value">{{ $summary['classes'] }}</div></div></div>
        <div class="col-6 col-md-4 col-xl-2"><div class="mini-stat"><div class="label">Contact hours</div><div class="value">{{ $summary['hours'] }}</div></div></div>
        <div class="col-6 col-md-4 col-xl-2"><div class="mini-stat"><div class="label">Teaching days</div><div class="value">{{ $summary['days'] }}</div></div></div>
        <div class="col-6 col-md-4 col-xl-2"><div class="mini-stat"><div class="label">Rooms</div><div class="value">{{ $summary['rooms'] }}</div></div></div>
        <div class="col-6 col-md-4 col-xl-2"><div class="mini-stat"><div class="label">{{ $v === 'faculty' ? 'Sections taught' : 'Teachers' }}</div><div class="value">{{ $v === 'faculty' ? $summary['sections'] : $summary['faculty'] }}</div></div></div>
        <div class="col-6 col-md-4 col-xl-2"><div class="mini-stat"><div class="label">Day span</div><div class="value" style="font-size:1rem">{{ $summary['first'] ? \App\Support\Time::pretty($summary['first']).' – '.\App\Support\Time::pretty($summary['last']) : '—' }}</div></div></div>
    </div>
    @endunless

    @if($master && $state['layout'] === 'grid')
        @include('routine._master')
    @elseif($classes->isEmpty())
        <div class="card"><div class="card-body text-center text-muted py-5"><i class="bi bi-calendar2-x fs-2 d-block mb-2"></i>No classes found.
            @if($canAdd)<div class="mt-3"><a href="{{ route('schedules.create', $addBase) }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Add classes</a></div>@endif
        </div></div>
    @elseif($state['layout'] === 'grid')
        @include('routine._traffic-key')
        <div class="card">
            <div class="table-responsive">
                <table class="table week-grid mb-0">
                    <thead>
                    <tr>
                        <th class="day-col">Day</th>
                        @foreach($slots as $s)<th class="slot-th traffic-{{ $traffic[$s->id]['level'] ?? 'none' }}" title="{{ $traffic[$s->id]['n'] ?? 0 }} {{ Str::plural('class', $traffic[$s->id]['n'] ?? 0) }} in this slot">{{ $s->label }}<small>{{ $s->range() }}</small>@if(! empty($traffic[$s->id]['n']))<span class="traffic-n">{{ $traffic[$s->id]['n'] }} {{ Str::plural('class', $traffic[$s->id]['n']) }}</span>@endif</th>@endforeach
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($grid as $day => $cells)
                        @php $empty = empty($cells); @endphp
                        <tr class="{{ $day === $today ? 'is-today' : '' }} {{ $empty ? 'is-empty' : '' }}">
                            <th class="day-col">{{ Days::name($day) }}@if($day === $today)<span class="today-tag">today</span>@endif</th>
                            @foreach($slots as $s)
                                <td class="{{ $canAdd ? 'can-add' : '' }}">
                                    @if($canAdd && empty($cells[$s->id]))
                                        <a class="cell-add d-print-none" href="{{ route('schedules.create', $addBase + ['day' => $day, 'start_time' => substr($s->start_time, 0, 5), 'end_time' => substr($s->end_time, 0, 5)]) }}" title="Add a class on {{ Days::name($day) }}, {{ $s->label }}"><i class="bi bi-plus-lg"></i></a>
                                    @endif
                                    @foreach($cells[$s->id] ?? [] as $c)
                                        @php $cont = ! empty($spill[$day][$s->id][$c->id]); @endphp
                                        <div class="wk-chip {{ $cont ? 'spill' : '' }}" style="--c: {{ $c->department->color }}" title="{{ $cont ? 'Continued from the slot before, until '.\App\Support\Time::pretty($c->end_time).' · ' : '' }}{{ $c->department->code }} · {{ $c->course_code }} {{ $c->section }} · {{ $c->faculty }} · {{ $c->room?->label() }} · {{ $c->timeRange() }}{{ $c->week_pattern !== 'all' ? ' · '.$c->week_pattern.' weeks' : '' }}">
                                            <div class="d-flex justify-content-between gap-1">
                                                <b>{{ $c->course_code }}</b>
                                                @if($v !== 'section' || $c->class_type === 'lab')<span class="sec">{{ $v !== 'section' ? $c->section : '' }}{{ $c->class_type === 'lab' ? ' lab' : '' }}</span>@endif
                                            </div>
                                            <div class="sub">{{ $chipLine($c) }}</div>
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
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white border-bottom-0 pb-0">
                @include('partials.legend', ['items' => $classes->pluck('department')->unique('id')->sortBy('code')
                    ->map(fn ($d) => [['style' => 'background:'.$d->color], $d->code.' — '.$d->name])->values()
                    ->push([['class' => 'master-idle-sw'], 'hatched row = no class that day'])->all()])
            </div>
            <div class="card-footer small text-muted border-top-0">Each chip's left edge and tint is the colour of the department teaching it. "lab" marks a lab class; Odd/Even = alternate weeks. A class longer than one slot appears in every slot it covers; a faded "continued" chip is a class that runs a few minutes into the next slot (for example 5:30 – 7:10 PM shows in Evening 2 too). The time is shown when it does not match the slot.@if($canAdd) Hover an empty cell and click <i class="bi bi-plus-lg"></i> to add a class there.@endif</div>
        </div>
    @else
        <div class="card">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>Day</th><th>Time</th><th>Course</th><th>Section</th><th>Teacher</th><th>Room</th><th>Department</th><th>Type</th></tr></thead>
                    <tbody>
                    @foreach($classes->groupBy('day') as $day => $list)
                        <tr class="group-row"><th colspan="8">{{ Days::name($day) }} <span class="fw-normal text-muted">· {{ $list->count() }} {{ Str::plural('class', $list->count()) }}</span></th></tr>
                        @foreach($list as $c)
                            <tr>
                                <td class="text-muted small">{{ Days::short($c->day) }}</td>
                                <td class="text-nowrap">{{ $c->timeRange() }}</td>
                                <td class="fw-semibold">{{ $c->course_code }}</td>
                                <td><a href="{{ route('routine', ['view' => 'section', 'department_id' => $c->department_id, 'section' => $c->section]) }}">{{ $c->section }}</a></td>
                                <td><a href="{{ route('routine', ['view' => 'faculty', 'department_id' => $c->department_id, 'faculty' => $c->faculty]) }}">{{ $c->faculty }}</a></td>
                                <td class="text-nowrap"><a href="{{ route('routine', ['view' => 'room', 'room_id' => $c->room_id]) }}">{{ $c->room?->label() }}</a></td>
                                <td>{!! $c->department->badge() !!}</td>
                                <td class="small">{{ ucfirst($c->class_type) }}{{ $c->week_pattern !== 'all' ? ' · '.$c->week_pattern : '' }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endif
@endsection
