@extends('layouts.app')
@section('title', 'Upload routine')
@section('content')
@use(App\Support\Days)
<div class="row g-3">
<div class="col-lg-7">
    <h3 class="page-title mb-3"><i class="bi bi-upload text-primary"></i> Bulk upload a routine</h3>
    <form method="POST" action="{{ route('imports.store') }}" enctype="multipart/form-data" class="card">
        @csrf
        <div class="card-body row g-3">
            <div class="col-md-6">
                <label class="form-label">Semester</label>
                <select name="semester_id" class="form-select" required>
                    @foreach($semesters as $s)<option value="{{ $s->id }}" @selected(old('semester_id', $semester?->id) == $s->id)>{{ $s->name }}{{ $s->is_active ? ' (active)' : '' }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">Academic Program</label>
                <select name="department_id" class="form-select" required>
                    @foreach($departments as $d)<option value="{{ $d->id }}" @selected(old('department_id') == $d->id)>{{ $d->code }} — {{ $d->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-12">
                <label class="form-label">Routine file (.xlsx, .xls or .csv)</label>
                <input type="file" name="file" accept=".xlsx,.xls,.csv" class="form-control" required>
            </div>
            <div class="col-md-8">
                <label class="form-label">File layout</label>
                <select name="format" class="form-select">
                    @foreach($formats as $k => $v)<option value="{{ $k }}" @selected(old('format', 'auto') === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Day <small class="text-muted">(if the file has no day names)</small></label>
                <select name="day" class="form-select">
                    <option value="">— from file —</option>
                    @foreach(Days::ALL as $k => $v)<option value="{{ $k }}" @selected(old('day') === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-12">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="replace" value="1" id="replace" checked>
                    <label class="form-check-label" for="replace">Replace this program's existing routine for the semester (recommended when re-uploading an updated routine)</label>
                </div>
            </div>
        </div>
        <div class="card-footer bg-white text-end">
            <button class="btn btn-primary"><i class="bi bi-upload"></i> Upload &amp; import</button>
        </div>
    </form>
</div>
<div class="col-lg-5">
    <div class="card">
        <div class="card-header">Supported layouts</div>
        <div class="card-body small">
            <p><b>1. Room × Slot grid (CSE style)</b><br>Day title rows (<i>SATURDAY</i>…), a row of slot times (<i>8:00 AM - 9:20 AM</i>…), a <i>Course Code | Section | Faculty</i> row, then one row per room.</p>
            <p><b>2. Room × Period grid (ECSE style)</b><br>Header <i>Room | 8:00-8:50 | 8:50-9:40 …</i>; each cell like <i>CSE 4351-9B #FZA</i>. Merged cells become longer classes; <i>Odd (w1,w3)</i> / <i>Even (w2,w4)</i> rows become odd/even-week labs. Choose the day (e.g. Friday) if the sheet has none.</p>
            <p><b>3. Flat list</b> — one class per row. <a href="{{ route('imports.template') }}"><i class="bi bi-file-earmark-excel"></i> Download template</a></p>
            <hr>
            <p class="mb-1"><b>Rooms</b> may be written as <i>401</i>, <i>401 (MB)</i>, <i>108-TB</i>, <i>B-003(MB)</i>, <i>406(LAB)</i>. Unknown rooms are created automatically and listed in the import report.</p>
            <p class="mb-0 text-muted">PDF routines must first be converted to Excel (or entered with the template) — PDFs have no reliable table structure.</p>
        </div>
    </div>
</div>
</div>
@endsection
