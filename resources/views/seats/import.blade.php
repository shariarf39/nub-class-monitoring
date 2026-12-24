@extends('layouts.app')
@section('title', 'Bulk upload students')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
        <div class="eyebrow mb-1">Seat check</div>
        <h3 class="page-title"><i class="bi bi-cloud-arrow-up text-primary"></i> Bulk upload registered students</h3>
        <div class="page-sub">Upload the course-wise number of registered students. The room fit analysis runs on its own after the upload.</div>
    </div>
    <a href="{{ route('seats.enrollments') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-person-lines-fill me-1"></i>Registered students</a>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-body">
                <form method="POST" action="{{ route('seats.import.store') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="row g-2 mb-3">
                        <div class="col-md-6"><label class="form-label small mb-0">Semester</label>
                            <select name="semester_id" class="form-select" required>
                                @foreach($semesters as $s)<option value="{{ $s->id }}" @selected(old('semester_id', $semester?->id) == $s->id)>{{ $s->name }}{{ $s->is_active ? ' · active' : '' }}</option>@endforeach
                            </select></div>
                        <div class="col-md-6"><label class="form-label small mb-0">Department</label>
                            <select name="department_id" class="form-select">
                                @if($departments->count() > 1)<option value="">From the file's "department" column</option>@endif
                                @foreach($departments as $d)<option value="{{ $d->id }}" @selected(old('department_id') == $d->id)>{{ $d->code }} — {{ $d->name }}</option>@endforeach
                            </select></div>
                    </div>
                    <div class="mb-3"><label class="form-label small mb-0">File (Excel or CSV)</label>
                        <input type="file" name="file" class="form-control @error('file') is-invalid @enderror" accept=".xlsx,.xls,.csv" required>
                        @error('file')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="replace" value="1" id="replace" @checked(old('replace'))>
                        <label class="form-check-label" for="replace">Replace the department's whole list for this semester
                            <span class="d-block small text-muted">Off: sections in the file are added or their numbers changed; the rest stay as they are.</span></label>
                    </div>
                    <button class="btn btn-primary"><i class="bi bi-upload me-1"></i>Upload and check</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><i class="bi bi-file-earmark-spreadsheet me-1 text-success"></i> File layout</div>
            <div class="card-body small">
                <p class="mb-2">One row per section, with a header row. Column names may be in any order:</p>
                <table class="table table-sm table-bordered mb-2">
                    <thead class="table-light"><tr><th>department</th><th>course_code</th><th>section</th><th>course_title</th><th>students</th><th>teacher</th></tr></thead>
                    <tbody><tr><td>CSE</td><td>CSE 1101</td><td>A</td><td>Computer Fundamentals</td><td>42</td><td>ABC</td></tr></tbody>
                </table>
                <ul class="mb-3 ps-3">
                    <li><strong>course_code</strong>, <strong>section</strong> and <strong>students</strong> are needed. The headers of the registration sheet ("Course Code", "Section", "No. Of Student", "Teacher") also work.</li>
                    <li><strong>department</strong> is the department code; not needed when a department is chosen above.</li>
                    <li>Section is the registration letter (A, B, …). A routine section such as "7A" or "2A (A,B)" is matched to it on its own.</li>
                </ul>
                <a href="{{ route('seats.template') }}" class="btn btn-outline-success btn-sm"><i class="bi bi-download me-1"></i>Download template</a>
            </div>
        </div>
    </div>
</div>
@endsection
