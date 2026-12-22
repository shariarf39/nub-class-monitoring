@extends('layouts.app')
@section('title', 'Book a room')
@section('content')
@use(App\Models\Booking)
<div class="row justify-content-center">
<div class="col-lg-8">
<h3 class="page-title mb-1"><i class="bi bi-bookmark-plus text-success"></i> Book a free room</h3>
<p class="page-sub mb-3">
    @if(auth()->user()->hasGlobalAccess())
        As ACAD, you book on behalf of a department — the department head/coordinator then approves it.
    @else
        Your request goes to ACAD for approval. Requests are handled first come, first served.
    @endif
</p>

@if($conflicts && request('end_time') && ! \App\Support\Hours::bookableOn($date, request('end_time')))
    <div class="alert alert-secondary"><i class="bi bi-lock"></i> {{ \App\Support\Hours::message() }}</div>
@elseif($conflicts)
    @if($conflicts['classes']->isNotEmpty() || $conflicts['approved']->isNotEmpty())
        <div class="alert alert-danger"><i class="bi bi-x-circle"></i> This room is <b>not free</b> at that time:
            <ul class="mb-0">
                @foreach($conflicts['classes'] as $c)<li>Class {{ $c->department->code }} {{ $c->title() }} ({{ $c->timeRange() }})</li>@endforeach
                @foreach($conflicts['approved'] as $b)<li>Booking by {{ $b->department->code }} ({{ $b->timeRange() }})</li>@endforeach
            </ul></div>
    @elseif($conflicts['pending']->isNotEmpty())
        <div class="alert alert-warning"><i class="bi bi-hourglass-split"></i> The room is free, but {{ $conflicts['pending']->count() }} earlier request(s) for this time are waiting — you will be behind them in the queue.</div>
    @else
        <div class="alert alert-success"><i class="bi bi-check-circle"></i> The room is free at that time.</div>
    @endif
@endif

<form method="POST" action="{{ route('bookings.store') }}" class="card">
    @csrf
    <div class="card-body row g-3">
        <div class="col-md-6">
            <label class="form-label">Room</label>
            <select name="room_id" class="form-select" required>
                <option value="">Choose…</option>
                @foreach($rooms->groupBy('building') as $b => $list)
                    <optgroup label="{{ $b }}">
                        @foreach($list as $r)<option value="{{ $r->id }}" @selected(old('room_id', $roomId) == $r->id)>{{ $r->label() }}{{ $r->type === 'lab' ? ' · '.($r->lab_name ?: 'lab') : '' }} ({{ $r->capacity ?? '?' }} seats)</option>@endforeach
                    </optgroup>
                @endforeach
            </select>
        </div>
        <div class="col-md-6">
            <label class="form-label">For department</label>
            <select name="department_id" class="form-select" required>
                @foreach($departments as $d)<option value="{{ $d->id }}" @selected(old('department_id') == $d->id)>{{ $d->code }} — {{ $d->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">Date</label>
            <input type="date" name="date" min="{{ today()->toDateString() }}" value="{{ old('date', $date->toDateString()) }}" class="form-control" required>
        </div>
        <div class="col-md-4">
            <label class="form-label">From</label>
            <input type="time" name="start_time" id="start_time" value="{{ old('start_time', request('start_time')) }}" class="form-control" required>
        </div>
        <div class="col-md-4">
            <label class="form-label">To</label>
            <input type="time" name="end_time" id="end_time" value="{{ old('end_time', request('end_time')) }}" class="form-control" required>
        </div>
        <div class="col-12">
            <span class="small text-muted me-2">Quick fill:</span>
            @foreach($slots as $s)
                <button type="button" class="btn btn-sm btn-outline-secondary py-0 mb-1" onclick="document.getElementById('start_time').value='{{ substr($s->start_time,0,5) }}';document.getElementById('end_time').value='{{ substr($s->end_time,0,5) }}'">{{ $s->label }}</button>
            @endforeach
            <button type="submit" formmethod="GET" formaction="{{ route('bookings.create') }}" class="btn btn-sm btn-outline-primary py-0 mb-1 ms-2" formnovalidate><i class="bi bi-search"></i> Check availability</button>
            <div class="form-text"><i class="bi bi-clock me-1"></i>Saturday to Thursday a room can be booked until 5:20 PM. Evening slots (5:30 PM onward) can be booked only on Friday.</div>
        </div>
        <div class="col-md-5">
            <label class="form-label">Purpose</label>
            <select name="purpose" class="form-select" required>
                @foreach(Booking::PURPOSES as $k => $v)<option value="{{ $k }}" @selected(old('purpose') === $k)>{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-7">
            <label class="form-label">Title</label>
            <input name="title" value="{{ old('title') }}" maxlength="150" class="form-control" placeholder="e.g. Make-up class CSE 2215 (5A)" required>
        </div>
        <div class="col-md-9">
            <label class="form-label">Details <small class="text-muted">(optional)</small></label>
            <textarea name="description" rows="2" class="form-control">{{ old('description') }}</textarea>
        </div>
        <div class="col-md-3">
            <label class="form-label">Expected people</label>
            <input type="number" name="expected_attendees" min="1" value="{{ old('expected_attendees') }}" class="form-control">
        </div>
    </div>
    <div class="card-footer bg-white text-end">
        <a href="{{ route('bookings.index') }}" class="btn btn-light">Cancel</a>
        <button class="btn btn-success"><i class="bi bi-send"></i> Submit booking</button>
    </div>
</form>
</div>
</div>
@endsection
