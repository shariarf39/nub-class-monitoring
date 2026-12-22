@extends('layouts.app')
@section('title', 'Room')
@section('content')
<div class="row justify-content-center"><div class="col-lg-7">
<h3 class="page-title mb-3">{{ $room->exists ? 'Edit room '.$room->label() : 'Add room' }}</h3>
<form method="POST" action="{{ $room->exists ? route('admin.rooms.update', $room) : route('admin.rooms.store') }}" class="card">
    @csrf @if($room->exists) @method('PUT') @endif
    <div class="card-body row g-3">
        <div class="col-md-4"><label class="form-label">Room number</label><input name="number" value="{{ old('number', $room->number) }}" class="form-control" placeholder="401, B003, SB007A" required></div>
        <div class="col-md-4"><label class="form-label">Building</label>
            <select name="building" class="form-select">@foreach(\App\Support\RoomCode::BUILDINGS as $k => $v)<option value="{{ $k }}" @selected(old('building', $room->building) === $k)>{{ $v }}</option>@endforeach</select>
            <div class="form-text">Numbers starting with B / SB are always Basement.</div></div>
        <div class="col-md-4"><label class="form-label">Floor</label><input type="number" name="floor" value="{{ old('floor', $room->floor) }}" class="form-control"></div>
        <div class="col-md-4"><label class="form-label">Seats</label><input type="number" name="capacity" value="{{ old('capacity', $room->capacity) }}" class="form-control"></div>
        <div class="col-md-4"><label class="form-label">Type</label>
            <select name="type" class="form-select"><option value="classroom" @selected(old('type', $room->type) === 'classroom')>Classroom</option><option value="lab" @selected(old('type', $room->type) === 'lab')>Lab</option></select></div>
        <div class="col-md-4"><label class="form-label">Lab owner</label>
            <select name="owner_department_id" class="form-select"><option value="">—</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected(old('owner_department_id', $room->owner_department_id) == $d->id)>{{ $d->code }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label">Lab name</label><input name="lab_name" value="{{ old('lab_name', $room->lab_name) }}" class="form-control"></div>
        <div class="col-12"><label class="form-label">Notes</label><input name="notes" value="{{ old('notes', $room->notes) }}" class="form-control"></div>
        <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked(old('is_active', $room->is_active))><label for="act" class="form-check-label">Active (shown in searches and analytics)</label></div>
        <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" name="in_capacity" value="1" id="incap" @checked(old('in_capacity', $room->in_capacity ?? true))><label for="incap" class="form-check-label">Teaching room: count in capacity and idle figures (untick for a special room such as a contest lab)</label></div>
    </div>
    <div class="card-footer bg-white text-end"><a href="{{ route('admin.rooms.index') }}" class="btn btn-light">Cancel</a> <button class="btn btn-primary">Save</button></div>
</form>
</div></div>
@endsection
