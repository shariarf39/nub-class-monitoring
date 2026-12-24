@extends('layouts.app')
@section('title', 'Academic Program')
@section('content')
<div class="row justify-content-center"><div class="col-lg-6">
<h3 class="page-title mb-3">{{ $department->exists ? 'Edit '.$department->code : 'Add program' }}</h3>
<form method="POST" action="{{ $department->exists ? route('admin.departments.update', $department) : route('admin.departments.store') }}" class="card">
    @csrf @if($department->exists) @method('PUT') @endif
    <div class="card-body row g-3">
        <div class="col-md-4"><label class="form-label">Code</label><input name="code" value="{{ old('code', $department->code) }}" class="form-control" required></div>
        <div class="col-md-8"><label class="form-label">Name</label><input name="name" value="{{ old('name', $department->name) }}" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label">Shift</label>
            <select name="shift" class="form-select"><option value="day" @selected(old('shift', $department->shift) === 'day')>Day</option><option value="evening" @selected(old('shift', $department->shift) === 'evening')>Evening / Weekend</option></select></div>
        <div class="col-md-6"><label class="form-label">Colour</label><input type="color" name="color" value="{{ old('color', $department->color) }}" class="form-control form-control-color w-100"></div>
        <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked(old('is_active', $department->is_active))><label for="act" class="form-check-label">Active</label></div>
    </div>
    <div class="card-footer bg-white text-end"><a href="{{ route('admin.departments.index') }}" class="btn btn-light">Cancel</a> <button class="btn btn-primary">Save</button></div>
</form>
</div></div>
@endsection
