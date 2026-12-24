@extends('layouts.app')
@section('title', 'Registered students')
@section('content')
@php $form = $edit; @endphp
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
        <div class="eyebrow mb-1">{{ $semester?->name ?? 'No semester' }} · Seat check</div>
        <h3 class="page-title"><i class="bi bi-person-lines-fill text-primary"></i> Registered students</h3>
        <div class="page-sub">Students registered in each course section. Every change updates the <a href="{{ route('seats.index') }}">room fit analysis</a> at once.</div>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('seats.import') }}" class="btn btn-primary btn-sm"><i class="bi bi-cloud-arrow-up me-1"></i>Bulk upload</a>
        <a href="{{ route('seats.index', $dept ? ['department_id' => $dept] : []) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-clipboard2-pulse me-1"></i>Room fit analysis</a>
    </div>
</div>

@if(session('import_errors'))
    <div class="alert alert-warning"><strong>{{ count(session('import_errors')) }} rows were skipped:</strong>
        <ul class="mb-0 small">@foreach(array_slice(session('import_errors'), 0, 15) as $e)<li>{{ $e }}</li>@endforeach</ul>
        @if(count(session('import_errors')) > 15)<div class="small">…and {{ count(session('import_errors')) - 15 }} more.</div>@endif
    </div>
@endif

<div class="d-flex flex-wrap gap-2 mb-3">
    <a href="{{ route('seats.enrollments') }}" class="period-pill small {{ ! $dept ? 'active' : '' }}">All</a>
    @foreach($departments as $d)
        @php $sum = $summary[$d->id] ?? null; @endphp
        <a href="{{ route('seats.enrollments', ['department_id' => $d->id]) }}" class="period-pill small {{ $dept === $d->id ? 'active' : '' }} {{ $sum ? '' : 'opacity-50' }}"
           title="{{ $sum ? $sum->sections.' sections, '.$sum->students.' students' : 'not uploaded' }}">{{ $d->code }}@if($sum) · {{ $sum->sections }}@endif</a>
    @endforeach
</div>

<div class="row g-3">
    <div class="col-xl-4 order-xl-2">
        <div class="card">
            <div class="card-header"><i class="bi bi-{{ $form ? 'pencil-square' : 'plus-circle' }} me-1 text-primary"></i> {{ $form ? 'Change '.$form->course_code.' section '.$form->section : 'Add or change one section' }}</div>
            <div class="card-body">
                <form method="POST" action="{{ $form ? route('seats.enrollments.update', $form) : route('seats.enrollments.store') }}">
                    @csrf
                    @if($form) @method('PUT') @endif
                    <div class="mb-2"><label class="form-label small mb-0">Department</label>
                        <select name="department_id" class="form-select form-select-sm" required>
                            @foreach($departments as $d)<option value="{{ $d->id }}" @selected(old('department_id', $form?->department_id ?? $dept) == $d->id)>{{ $d->code }} — {{ $d->name }}</option>@endforeach
                        </select></div>
                    <div class="row g-2 mb-2">
                        <div class="col-7"><label class="form-label small mb-0">Course code</label>
                            <input name="course_code" value="{{ old('course_code', $form?->course_code) }}" class="form-control form-control-sm @error('course_code') is-invalid @enderror" placeholder="CSE 1101" required>
                            @error('course_code')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <div class="col-5"><label class="form-label small mb-0">Section</label>
                            <input name="section" value="{{ old('section', $form?->section) }}" class="form-control form-control-sm @error('section') is-invalid @enderror" placeholder="A" maxlength="10" required>
                            @error('section')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    </div>
                    <div class="mb-2"><label class="form-label small mb-0">Course title <span class="text-muted">(optional)</span></label>
                        <input name="course_title" value="{{ old('course_title', $form?->course_title) }}" class="form-control form-control-sm"></div>
                    <div class="row g-2 mb-3">
                        <div class="col-6"><label class="form-label small mb-0">Students</label>
                            <input type="number" min="0" max="5000" name="students" value="{{ old('students', $form?->students) }}" class="form-control form-control-sm @error('students') is-invalid @enderror" required>
                            @error('students')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <div class="col-6"><label class="form-label small mb-0">Teacher <span class="text-muted">(initial)</span></label>
                            <input name="teacher" value="{{ old('teacher', $form?->teacher) }}" class="form-control form-control-sm" maxlength="30"></div>
                    </div>
                    <div class="d-flex gap-2">
                        <button class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1"></i>Save</button>
                        @if($form)<a href="{{ route('seats.enrollments', ['department_id' => $form->department_id]) }}" class="btn btn-light btn-sm">Cancel</a>@endif
                    </div>
                    @unless($form)<div class="form-text">Saving a course and section that is already listed changes its number.</div>@endunless
                </form>
            </div>
        </div>
    </div>

    <div class="col-xl-8 order-xl-1">
        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span><i class="bi bi-list-ol me-1 text-primary"></i> {{ $rows->count() }} sections · {{ number_format($rows->sum('students')) }} students</span>
                <form method="GET" class="d-flex gap-1">
                    @if($dept)<input type="hidden" name="department_id" value="{{ $dept }}">@endif
                    <input type="search" name="q" value="{{ $q }}" class="form-control form-control-sm" placeholder="Course, title, teacher…">
                    <button class="btn btn-light btn-sm"><i class="bi bi-search"></i></button>
                </form>
            </div>
            <div class="table-responsive" style="max-height: 70vh">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light" style="position:sticky;top:0;z-index:1"><tr><th>Dept</th><th>Course</th><th>Section</th><th>Title</th><th class="text-end">Students</th><th>Teacher</th><th></th></tr></thead>
                    <tbody>
                    @forelse($rows as $e)
                        <tr @class(['table-primary' => $form?->id === $e->id])>
                            <td><span class="dept-dot" style="background:{{ $e->department->color }}"></span>{{ $e->department->code }}</td>
                            <td class="fw-semibold text-nowrap">{{ $e->course_code }}</td>
                            <td>{{ $e->section }}</td>
                            <td class="small">{{ $e->course_title }}</td>
                            <td class="text-end fw-semibold">{{ $e->students }}</td>
                            <td class="small text-muted">{{ $e->teacher }}</td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('seats.enrollments', array_filter(['department_id' => $dept, 'q' => $q, 'edit' => $e->id])) }}" class="btn btn-sm btn-light" title="Change"><i class="bi bi-pencil"></i></a>
                                <form method="POST" action="{{ route('seats.enrollments.destroy', $e) }}" class="d-inline" onsubmit="return confirm('Remove {{ $e->course_code }} section {{ $e->section }}?')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-sm btn-light text-danger" title="Remove"><i class="bi bi-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">No sections yet. <a href="{{ route('seats.import') }}">Upload a list</a> or add one on the right.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
