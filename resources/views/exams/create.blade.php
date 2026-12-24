@extends('layouts.app')
@section('title', 'Add exams')
@section('content')
@php
    use App\Models\ExamSchedule;
    $start = old('rows') ?: [['date' => '', 'start_time' => '', 'end_time' => '']];
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
    <div>
        <div class="eyebrow mb-1">Exam routine</div>
        <h3 class="page-title">Add exams</h3>
        <div class="page-sub">One row per course/section and room. A course written in several rooms = several rows with the same course.</div>
    </div>
    <a href="{{ route('exams.index') }}" class="btn btn-light btn-sm"><i class="bi bi-list-ul me-1"></i>Exam routine</a>
</div>

<form method="POST" action="{{ route('exams.store') }}" autocomplete="off">
    @csrf
    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-sm-6 col-lg-2">
                    <label class="form-label">Semester</label>
                    <select name="semester_id" class="form-select">
                        @foreach($semesters as $s)<option value="{{ $s->id }}" @selected(old('semester_id', $semester?->id) == $s->id)>{{ $s->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-sm-6 col-lg-4">
                    <label class="form-label">Academic Program</label>
                    <select name="department_id" class="form-select">
                        @foreach($departments as $d)<option value="{{ $d->id }}" @selected(old('department_id', $departmentId) == $d->id)>{{ $d->code }} — {{ $d->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label">Exam</label>
                    <select name="exam_type" class="form-select">
                        @foreach(ExamSchedule::TYPES as $k => $l)<option value="{{ $k }}" @selected(old('exam_type', 'mid') === $k)>{{ $l }}</option>@endforeach
                    </select>
                </div>
                <div class="col-lg-3 d-flex gap-2 justify-content-lg-end">
                    <button type="button" class="btn btn-outline-primary btn-sm" data-add="1"><i class="bi bi-plus-lg me-1"></i>Add row</button>
                    <button type="button" class="btn btn-outline-primary btn-sm" data-add="5">+5 rows</button>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="table-responsive">
            <table class="table batch-table align-middle mb-0">
                <thead><tr>
                    <th style="width:2rem">#</th><th style="width:64px"></th>
                    <th style="min-width:140px">Date</th><th style="min-width:112px">Start</th><th style="min-width:112px">End</th>
                    <th style="min-width:110px">Course</th><th style="min-width:170px">Title <span class="fw-normal text-lowercase">(optional)</span></th>
                    <th style="min-width:80px">Section</th><th style="min-width:160px">Room</th><th style="min-width:80px">Students</th><th style="min-width:130px">Invigilators</th>
                </tr></thead>
                <tbody id="rows"></tbody>
            </table>
        </div>
        <div class="card-footer small text-muted">Invigilators: initials separated by commas, e.g. <code>TAS, MLK</code>. Duplicate a row to put the same course in another room.</div>
    </div>

    <div class="card action-bar">
        <div class="card-body d-flex flex-wrap align-items-center gap-3 py-2">
            <div class="form-check mb-0">
                <input class="form-check-input" type="checkbox" name="cancel_classes" value="1" id="cancelClasses" @checked(old('cancel_classes', true))>
                <label class="form-check-label small" for="cancelClasses">Cancel regular classes in these rooms at exam time (reason: exam)</label>
            </div>
            <div class="form-check mb-0">
                <input class="form-check-input" type="checkbox" name="allow_clash" value="1" id="allowClash" @checked(old('allow_clash'))>
                <label class="form-check-label small" for="allowClash">Save even if there is a clash</label>
            </div>
            <button class="btn btn-primary ms-lg-auto"><i class="bi bi-check2-all me-1"></i>Save exams</button>
        </div>
    </div>
</form>

<template id="rowTpl">
    <tr>
        <td class="text-muted small row-no"></td>
        <td class="text-nowrap row-actions">
            <button type="button" class="btn btn-sm btn-light" data-dup title="Duplicate row"><i class="bi bi-copy"></i></button>
            <button type="button" class="btn btn-sm btn-light text-danger" data-del title="Remove row"><i class="bi bi-trash"></i></button>
        </td>
        <td><input type="date" class="form-control form-control-sm" data-f="date" min="{{ $semester?->start_date?->toDateString() }}" max="{{ $semester?->end_date?->toDateString() }}"></td>
        <td><input type="time" class="form-control form-control-sm" data-f="start_time"></td>
        <td><input type="time" class="form-control form-control-sm" data-f="end_time"></td>
        <td><input type="text" class="form-control form-control-sm text-uppercase" data-f="course_code" placeholder="CSE 1101"></td>
        <td><input type="text" class="form-control form-control-sm" data-f="course_title" placeholder="Structured Programming"></td>
        <td><input type="text" class="form-control form-control-sm text-uppercase" data-f="section" placeholder="1A"></td>
        <td><select class="form-select form-select-sm" data-f="room_id"><option value="">Choose…</option>@foreach($rooms as $r)<option value="{{ $r->id }}">{{ $r->label() }}{{ $r->capacity ? ' · '.$r->capacity : '' }}</option>@endforeach</select></td>
        <td><input type="number" min="1" class="form-control form-control-sm" data-f="students"></td>
        <td><input type="text" class="form-control form-control-sm text-uppercase" data-f="invigilators" placeholder="TAS, MLK"></td>
    </tr>
</template>
@endsection

@push('scripts')
<script>
(() => {
    const F = ['date', 'start_time', 'end_time', 'course_code', 'course_title', 'section', 'room_id', 'students', 'invigilators'];
    const START = @json(array_values($start));
    const ERRORS = @json($errors->getMessages());
    const tbody = document.getElementById('rows'), tpl = document.getElementById('rowTpl');
    const get = tr => Object.fromEntries(F.map(f => [f, tr.querySelector(`[data-f="${f}"]`).value]));
    const set = (tr, d) => F.forEach(f => { if (d[f] != null) tr.querySelector(`[data-f="${f}"]`).value = f.endsWith('_time') ? String(d[f]).slice(0, 5) : d[f]; });
    const renumber = () => [...tbody.rows].forEach((tr, i) => {
        tr.querySelector('.row-no').textContent = i + 1;
        F.forEach(f => tr.querySelector(`[data-f="${f}"]`).name = `rows[${i}][${f}]`);
    });
    const add = (d = {}, after = null) => {
        const tr = tpl.content.firstElementChild.cloneNode(true);
        const last = tbody.rows[tbody.rows.length - 1];
        const carry = last ? (({ date, start_time, end_time }) => ({ date, start_time, end_time }))(get(last)) : {};
        after ? after.after(tr) : tbody.appendChild(tr);
        set(tr, Object.assign({}, carry, d)); renumber(); return tr;
    };
    tbody.addEventListener('click', e => {
        const tr = e.target.closest('tr');
        if (e.target.closest('[data-dup]')) add(Object.assign(get(tr), { room_id: '' }), tr);
        if (e.target.closest('[data-del]') && tbody.rows.length > 1) { tr.remove(); renumber(); }
    });
    document.querySelectorAll('[data-add]').forEach(b => b.addEventListener('click', () => { for (let i = 0; i < +b.dataset.add; i++) add(); }));
    START.forEach(r => add(r));
    Object.entries(ERRORS).forEach(([k, m]) => {
        const x = k.match(/^rows\.(\d+)\.(\w+)$/), el = x && tbody.rows[+x[1]]?.querySelector(`[data-f="${x[2]}"]`);
        if (el) { el.classList.add('is-invalid'); el.title = m[0]; }
    });
})();
</script>
@endpush
