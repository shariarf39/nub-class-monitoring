@extends('layouts.app')
@section('title', 'Semester')
@section('content')
<div class="row justify-content-center"><div class="col-lg-6">
<h3 class="page-title mb-3">{{ $semester->exists ? 'Edit '.$semester->name : 'New semester' }}</h3>
<form method="POST" action="{{ $semester->exists ? route('admin.semesters.update', $semester) : route('admin.semesters.store') }}" class="card">
    @csrf @if($semester->exists) @method('PUT') @endif
    <div class="card-body row g-3">
        <div class="col-md-6"><label class="form-label">Term</label>
            <select name="term" class="form-select">@foreach(\App\Models\Semester::TERMS as $t)<option @selected(old('term', $semester->term) === $t)>{{ $t }}</option>@endforeach</select></div>
        <div class="col-md-6"><label class="form-label">Year</label><input type="number" name="year" value="{{ old('year', $semester->year) }}" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label">First day of classes</label><input type="date" name="start_date" value="{{ old('start_date', $semester->start_date?->toDateString()) }}" class="form-control" required>
            <div class="form-text">Week 1 starts on the Saturday of this week (used for odd/even-week labs).</div></div>
        <div class="col-md-6"><label class="form-label">Last day</label><input type="date" name="end_date" value="{{ old('end_date', $semester->end_date?->toDateString()) }}" class="form-control" required></div>
        @if(! $semester->exists && $others->isNotEmpty())
            <div class="col-12"><label class="form-label">Copy room allocation from</label>
                <select name="copy_from" class="form-select"><option value="">— start empty —</option>
                    @foreach($others as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select></div>
        @endif
        <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" class="form-control" rows="2">{{ old('notes', $semester->notes) }}</textarea></div>
        <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked($semester->is_active)><label for="act" class="form-check-label">Make this the active semester</label></div>
    </div>
    <div class="card-footer bg-white text-end"><a href="{{ route('admin.semesters.index') }}" class="btn btn-light">Cancel</a> <button class="btn btn-primary">Save</button></div>
</form>
</div></div>
@endsection
