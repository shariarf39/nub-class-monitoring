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
                <form method="POST" action="{{ $form ? route('seats.enrollments.update', $form) : route('seats.enrollments.store') }}" id="enr-form" data-suggest="{{ route('seats.suggest') }}">
                    @csrf
                    @if($form) @method('PUT') @endif
                    <div class="mb-2"><label class="form-label small mb-0">Academic Program</label>
                        <select name="department_id" id="enr-dept" class="form-select form-select-sm" required>
                            @foreach($departments as $d)<option value="{{ $d->id }}" @selected(old('department_id', $form?->department_id ?? $dept) == $d->id)>{{ $d->code }} — {{ $d->name }}</option>@endforeach
                        </select></div>
                    <div class="row g-2 mb-2">
                        <div class="col-7"><label class="form-label small mb-0">Course code</label>
                            <input name="course_code" id="enr-course" list="enr-courses" autocomplete="off" value="{{ old('course_code', $form?->course_code) }}" class="form-control form-control-sm text-uppercase @error('course_code') is-invalid @enderror" placeholder="Type to search…" required>
                            <datalist id="enr-courses"></datalist>
                            @error('course_code')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <div class="col-5"><label class="form-label small mb-0">Section</label>
                            <input name="section" id="enr-section" list="enr-sections" autocomplete="off" value="{{ old('section', $form?->section) }}" class="form-control form-control-sm text-uppercase @error('section') is-invalid @enderror" placeholder="A" maxlength="10" required>
                            <datalist id="enr-sections"></datalist>
                            @error('section')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    </div>
 <div id="enr-hint" class="fit-hint mb-2" hidden></div>
                    <div class="mb-2"><label class="form-label small mb-0">Course title <span class="text-muted">(optional)</span></label>
                        <input name="course_title" id="enr-title" value="{{ old('course_title', $form?->course_title) }}" class="form-control form-control-sm"></div>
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
                    <thead class="table-light" style="position:sticky;top:0;z-index:1"><tr><th>Program</th><th>Course</th><th>Section</th><th>Title</th><th class="text-end">Students</th><th>Teacher</th><th></th></tr></thead>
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
@push('scripts')
<script>
(() => {
    const form = document.getElementById('enr-form');
    if (!form) return;
    const program = document.getElementById('enr-dept'), course = document.getElementById('enr-course'), section = document.getElementById('enr-section');
    const title = document.getElementById('enr-title'), hint = document.getElementById('enr-hint');
    const courseList = document.getElementById('enr-courses'), sectionList = document.getElementById('enr-sections');
    let courses = [];
    // "cse1101", "Cse-1101 " -> "CSE 1101"
    const norm = v => v.toUpperCase().replace(/[-_]/g, ' ').replace(/\s+/g, ' ').trim().replace(/^([A-Z]+)\s*(\d)/, '$1 $2');
    const esc = v => String(v).replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
    const opt = (value, label) => { const o = document.createElement('option'); o.value = value; if (label) o.label = label; return o; };

    function load() {
        fetch(form.dataset.suggest + '?department_id=' + program.value, {headers: {Accept: 'application/json'}})
            .then(r => r.ok ? r.json() : [])
            .then(list => { courses = list; courseList.replaceChildren(...list.map(c => opt(c.code, c.title || ''))); show(); });
    }
    function show() {
        const code = norm(course.value), sec = section.value.trim().toUpperCase();
        const c = courses.find(x => x.code === code);
        sectionList.replaceChildren(...(c ? c.sections.map(s => opt(s, c.listed[s] !== undefined ? c.listed[s] + ' students listed' : 'in the routine')) : []));
        if (!code) { hint.hidden = true; return; }
        let html;
        if (!c) {
            const near = courses.filter(x => x.code.replace(' ', '').includes(code.replace(' ', ''))).slice(0, 4).map(x => x.code);
            html = '<span class="text-warning-emphasis"><i class="bi bi-exclamation-triangle me-1"></i>' + esc(code) + ' is not in this program\'s routine or list.</span>'
                + (near.length ? ' Did you mean ' + near.map(n => '<a href="#" data-code="' + esc(n) + '">' + esc(n) + '</a>').join(', ') + '?' : ' Check the code.');
        } else {
            html = '<i class="bi bi-check-circle text-success me-1"></i><strong>' + esc(c.code) + '</strong>' + (c.title ? ' · ' + esc(c.title) : '')
                + (c.routine.length ? '<br>In the routine: ' + c.routine.map(esc).join(', ') : '')
                + (c.sections.length ? '<br>Sections: ' + c.sections.map(s => '<a href="#" data-sec="' + esc(s) + '">' + esc(s) + '</a>' + (c.listed[s] !== undefined ? ' (' + c.listed[s] + ')' : '')).join(', ') : '');
            if (sec && c.listed[sec] !== undefined) html += '<br><span class="text-primary">Section ' + esc(sec) + ' is listed with ' + c.listed[sec] + ' students: saving changes the number.</span>';
            else if (sec && c.sections.length && !c.sections.includes(sec)) html += '<br><span class="text-warning-emphasis">Section ' + esc(sec) + ' is new for this course.</span>';
            if (c.title && !title.value) title.value = c.title;
        }
        hint.innerHTML = html;
        hint.hidden = false;
    }
    hint.addEventListener('click', e => {
        const a = e.target.closest('a'); if (!a) return;
        e.preventDefault();
        if (a.dataset.code) course.value = a.dataset.code;
        if (a.dataset.sec) section.value = a.dataset.sec;
        show();
    });
    course.addEventListener('input', show);
    course.addEventListener('change', () => { course.value = norm(course.value); show(); });
    section.addEventListener('input', () => { section.value = section.value.toUpperCase().replace(/[^A-Z0-9]/g, ''); show(); });
    program.addEventListener('change', load);
    load();
})();
</script>
@endpush
@endsection
