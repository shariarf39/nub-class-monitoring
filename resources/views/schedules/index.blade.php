@extends('layouts.app')
@section('title', 'Class schedule')
@section('content')
@use(App\Support\Days)
<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="page-title"><i class="bi bi-calendar-week text-primary"></i> Class schedule — {{ $semester?->name }}</h3>
        <div class="page-sub">{{ $schedules->total() }} classes. Add one by one, or bulk-upload a routine file.</div>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('schedules.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Add classes</a>
        <a href="{{ route('imports.create') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-upload"></i> Bulk upload</a>
    </div>
</div>

<form class="card mb-3" method="GET">
    <div class="card-body py-2 row g-2 align-items-end">
        <div class="col-auto"><label class="form-label small mb-0">Academic Program</label>
            <select name="department_id" class="form-select form-select-sm"><option value="">All mine</option>
                @foreach($departments as $d)<option value="{{ $d->id }}" @selected(request('department_id') == $d->id)>{{ $d->code }}</option>@endforeach</select></div>
        <div class="col-auto"><label class="form-label small mb-0">Day</label>
            <select name="day" class="form-select form-select-sm"><option value="">Any day</option>
                @foreach(Days::ALL as $k => $v)<option value="{{ $k }}" @selected(request('day') === $k)>{{ $v }}</option>@endforeach</select></div>
        <div class="col-auto"><label class="form-label small mb-0">Room</label>
            <select name="room_id" class="form-select form-select-sm"><option value="">Any room</option>
                @foreach($rooms as $r)<option value="{{ $r->id }}" @selected(request('room_id') == $r->id)>{{ $r->label() }}</option>@endforeach</select></div>
        <div class="col-auto"><label class="form-label small mb-0">Course / section / faculty</label>
            <input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="e.g. CSE 1101"></div>
        <div class="col-auto"><button class="btn btn-primary btn-sm">Filter</button></div>
    </div>
</form>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-sm table-hover mb-0 align-middle">
            <thead class="table-light"><tr><th>Program</th><th>Day</th><th>Time</th><th>Room</th><th>Course</th><th>Section</th><th>Faculty</th><th>Type</th><th>Source</th><th></th></tr></thead>
            @forelse($schedules as $c)
                <tr>
                    <td>{!! $c->department->badge() !!}</td>
                    <td>{{ $c->dayName() }}</td>
                    <td class="text-nowrap">{{ $c->timeRange() }}</td>
                    <td><a href="{{ route('rooms.show', $c->room) }}">{{ $c->room->label() }}</a></td>
                    <td class="fw-semibold">{{ $c->course_code }}</td>
                    <td>{{ $c->section }}</td>
                    <td>{{ $c->faculty }}</td>
                    <td>{{ ucfirst($c->class_type) }}{{ $c->week_pattern !== 'all' ? ' · '.$c->week_pattern : '' }}</td>
                    <td><small class="text-muted">{{ $c->import_batch_id ? 'upload #'.$c->import_batch_id : 'manual' }}</small></td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('cancellations.create', ['class_schedule_id' => $c->id]) }}" class="btn btn-sm btn-outline-danger py-0" title="Cancel on a date"><i class="bi bi-calendar-x"></i></a>
                        <a href="{{ route('schedules.edit', $c) }}" class="btn btn-sm btn-outline-secondary py-0"><i class="bi bi-pencil"></i></a>
                        <form method="POST" action="{{ route('schedules.destroy', $c) }}" class="d-inline" onsubmit="return confirm('Remove this class?')">@csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger py-0"><i class="bi bi-trash"></i></button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="10" class="text-muted p-3">No classes found.</td></tr>
            @endforelse
        </table>
        </div>
    </div>
</div>
<div class="mt-3">{{ $schedules->links() }}</div>

@if(request('department_id'))
<form method="POST" action="{{ route('schedules.bulk-delete') }}" class="mt-4 text-end" onsubmit="return confirm('Delete the WHOLE routine of this program for {{ $semester?->name }}?')">
    @csrf
    <input type="hidden" name="department_id" value="{{ request('department_id') }}">
    <input type="hidden" name="confirm" value="1">
    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> Delete this program's whole routine</button>
</form>
@endif
@endsection
