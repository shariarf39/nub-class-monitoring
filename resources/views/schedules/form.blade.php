@extends('layouts.app')
@section('title', $schedule->exists ? 'Edit class' : 'Add class')
@section('content')
@use(App\Support\Days)
<div class="row justify-content-center">
<div class="col-lg-8">
<h3 class="page-title mb-3">{{ $schedule->exists ? 'Edit class' : 'Add a class to the routine' }}</h3>
<form method="POST" action="{{ $schedule->exists ? route('schedules.update', $schedule) : route('schedules.store') }}" class="card">
    @csrf
    @if($schedule->exists) @method('PUT') @endif
    <div class="card-body row g-3">
        <div class="col-md-4">
            <label class="form-label">Semester</label>
            <select name="semester_id" class="form-select" required>
                @foreach($semesters as $s)<option value="{{ $s->id }}" @selected(old('semester_id', $schedule->semester_id ?? $semester?->id) == $s->id)>{{ $s->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">Academic Program</label>
            <select name="department_id" class="form-select" required>
                @foreach($departments as $d)<option value="{{ $d->id }}" @selected(old('department_id', $schedule->department_id) == $d->id)>{{ $d->code }} — {{ $d->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">Room</label>
            <select name="room_id" class="form-select" required>
                <option value="">Choose…</option>
                @foreach($rooms->groupBy('building') as $b => $list)
                    <optgroup label="{{ $b }}">
                        @foreach($list as $r)<option value="{{ $r->id }}" @selected(old('room_id', $schedule->room_id) == $r->id)>{{ $r->label() }}{{ $r->type === 'lab' ? ' · lab' : '' }} ({{ $r->capacity ?? '?' }})</option>@endforeach
                    </optgroup>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">Day</label>
            <select name="day" class="form-select" required>
                @foreach(Days::ALL as $k => $v)<option value="{{ $k }}" @selected(old('day', $schedule->day) === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">Start</label>
            <input type="time" name="start_time" id="start_time" value="{{ old('start_time', substr((string)$schedule->start_time,0,5)) }}" class="form-control" required>
        </div>
        <div class="col-md-4">
            <label class="form-label">End</label>
            <input type="time" name="end_time" id="end_time" value="{{ old('end_time', substr((string)$schedule->end_time,0,5)) }}" class="form-control" required>
        </div>
        <div class="col-12">
            <span class="small text-muted me-2">Quick fill:</span>
            @foreach($slots as $s)
                <button type="button" class="btn btn-sm btn-outline-secondary py-0 mb-1" onclick="document.getElementById('start_time').value='{{ substr($s->start_time,0,5) }}';document.getElementById('end_time').value='{{ substr($s->end_time,0,5) }}'">{{ $s->label }} {{ $s->range() }}</button>
            @endforeach
        </div>
        <div class="col-md-4">
            <label class="form-label">Course code</label>
            <input name="course_code" value="{{ old('course_code', $schedule->course_code) }}" class="form-control" placeholder="CSE 1101" required>
        </div>
        <div class="col-md-4">
            <label class="form-label">Section</label>
            <input name="section" value="{{ old('section', $schedule->section) }}" class="form-control" placeholder="1A">
        </div>
        <div class="col-md-4">
            <label class="form-label">Faculty (initial)</label>
            <input name="faculty" value="{{ old('faculty', $schedule->faculty) }}" class="form-control" placeholder="RUM">
        </div>
        <div class="col-md-4">
            <label class="form-label">Type</label>
            <select name="class_type" class="form-select">
                <option value="theory" @selected(old('class_type', $schedule->class_type) === 'theory')>Theory</option>
                <option value="lab" @selected(old('class_type', $schedule->class_type) === 'lab')>Lab</option>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">Weeks</label>
            <select name="week_pattern" class="form-select">
                <option value="all" @selected(old('week_pattern', $schedule->week_pattern) === 'all')>Every week</option>
                <option value="odd" @selected(old('week_pattern', $schedule->week_pattern) === 'odd')>Odd weeks (1, 3, 5…)</option>
                <option value="even" @selected(old('week_pattern', $schedule->week_pattern) === 'even')>Even weeks (2, 4, 6…)</option>
            </select>
        </div>
        <div class="col-md-4 d-flex align-items-end">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="allow_clash" value="1" id="clash">
                <label class="form-check-label small" for="clash">Allow clash (save even if the room is taken)</label>
            </div>
        </div>
    </div>
    <div class="card-footer bg-white text-end">
        <a href="{{ route('schedules.index') }}" class="btn btn-light">Cancel</a>
        <button class="btn btn-primary">Save</button>
    </div>
</form>
</div>
</div>
@endsection
