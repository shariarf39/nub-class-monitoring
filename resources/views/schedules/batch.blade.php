@extends('layouts.app')
@section('title', 'Add classes')
@section('content')
@php
    use App\Support\Days;
    $oldRows = old('rows');
    $startRows = $oldRows ?: [array_merge(['day' => 'SAT', 'class_type' => 'theory', 'week_pattern' => 'all'], $prefill)];
    $roomList = $rooms->map(fn ($r) => ['id' => $r->id, 'label' => $r->label(), 'number' => $r->number, 'building' => $r->building, 'type' => $r->type])->values();
    $slotList = $slots->map(fn ($s) => ['id' => $s->id, 'label' => $s->label, 'range' => $s->range(), 'start' => substr($s->start_time, 0, 5), 'end' => substr($s->end_time, 0, 5)])->values();
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
    <div>
        <div class="eyebrow mb-1">Routine</div>
        <h3 class="page-title">Add classes</h3>
        <div class="page-sub">Enter as many classes as you need, one per row. Each row is checked live for room, teacher and section clashes.</div>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('imports.create') }}" class="btn btn-light btn-sm"><i class="bi bi-cloud-arrow-up me-1"></i>Upload a whole routine file</a>
        <a href="{{ route('schedules.index') }}" class="btn btn-light btn-sm"><i class="bi bi-list-ul me-1"></i>Class schedule</a>
    </div>
</div>

<form method="POST" action="{{ route('schedules.store') }}" id="batchForm" autocomplete="off">
    @csrf
    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label">Semester</label>
                    <select name="semester_id" id="semester" class="form-select">
                        @foreach($semesters as $s)
                            <option value="{{ $s->id }}" @selected(old('semester_id', $semester?->id) == $s->id)>{{ $s->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-6 col-lg-4">
                    <label class="form-label">Academic Program</label>
                    <select name="department_id" id="department" class="form-select">
                        @foreach($departments as $d)
                            <option value="{{ $d->id }}" @selected(old('department_id', $departmentId) == $d->id)>{{ $d->code }} — {{ $d->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-5">
                    <div class="d-flex flex-wrap gap-2 justify-content-lg-end">
                        <button type="button" class="btn btn-outline-primary btn-sm" data-add="1"><i class="bi bi-plus-lg me-1"></i>Add row</button>
                        <button type="button" class="btn btn-outline-primary btn-sm" data-add="5">+5 rows</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#pasteModal"><i class="bi bi-clipboard-plus me-1"></i>Paste from Excel</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="table-responsive">
            <table class="table batch-table align-middle mb-0" id="grid">
                <thead>
                <tr>
                    <th style="width:2rem">#</th>
                    <th style="width:64px"></th>
                    <th style="min-width:88px">Day</th>
                    <th style="min-width:96px">Slot</th>
                    <th style="min-width:112px">Start</th>
                    <th style="min-width:112px">End</th>
                    <th style="min-width:190px">Room <span class="fw-normal text-lowercase">(✓ free)</span></th>
                    <th style="min-width:100px">Course</th>
                    <th style="min-width:70px">Section</th>
                    <th style="min-width:74px">Faculty</th>
                    <th style="min-width:96px">Type · Weeks</th>
                    <th style="min-width:84px">Check</th>
                </tr>
                </thead>
                <tbody id="rows"></tbody>
            </table>
        </div>
        <div class="card-footer d-flex flex-wrap gap-3 small text-muted">
            <span><i class="bi bi-check-circle-fill text-success"></i> no clash</span>
            <span><i class="bi bi-x-circle-fill text-danger"></i> room already taken (blocks saving)</span>
            <span><i class="bi bi-exclamation-triangle-fill text-warning"></i> teacher or section busy (warning)</span>
            <span class="ms-auto">Tip: <i class="bi bi-copy"></i> duplicates a row — then change only the day or section. Hover a red or amber status for details.</span>
        </div>
    </div>

    <div class="card action-bar">
        <div class="card-body d-flex flex-wrap align-items-center gap-3 py-2">
            <div class="small"><b id="rowCount">0</b> classes · <span id="sumOk" class="text-success">0 ok</span> · <span id="sumBad" class="text-danger">0 room clashes</span> · <span id="sumWarn" class="text-warning-emphasis">0 warnings</span></div>
            <div class="form-check ms-lg-auto mb-0">
                <input class="form-check-input" type="checkbox" name="allow_clash" value="1" id="allowClash" @checked(old('allow_clash'))>
                <label class="form-check-label small" for="allowClash">Save even if a room is taken</label>
            </div>
            <button class="btn btn-primary"><i class="bi bi-check2-all me-1"></i>Save all classes</button>
        </div>
    </div>
</form>

{{-- Paste from Excel --}}
<div class="modal fade" id="pasteModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0">
            <div class="modal-header"><h5 class="modal-title"><i class="bi bi-clipboard-plus me-1"></i>Paste rows from Excel</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Copy cells from Excel or Google Sheets and paste them here. Columns, in this order (Type and Weeks are optional):</p>
                <div class="paste-cols mb-2"><span>Day</span><span>Start</span><span>End</span><span>Room</span><span>Course</span><span>Section</span><span>Faculty</span><span>Type</span><span>Weeks</span></div>
                <textarea id="pasteBox" rows="9" class="form-control font-monospace small" placeholder="Sat	8:00	9:20	401 MB	CSE 1101	1A	RUM
Sun	Slot 2		B002	CSE 2203	3B	TAS	lab	odd"></textarea>
                <div class="small text-muted mt-2">Day: Sat / Saturday · Time: 8:00, 1:00 PM, 13:00 — or write <b>Slot 3</b> / <b>Evening 1</b> in Start · Room: 401 MB, 318 TB, B002.</div>
                <div id="pasteMsg" class="small mt-2"></div>
            </div>
            <div class="modal-footer">
                <div class="form-check me-auto"><input class="form-check-input" type="checkbox" id="pasteReplace"><label class="form-check-label small" for="pasteReplace">Replace the rows already in the grid</label></div>
                <button type="button" class="btn btn-primary" id="pasteGo">Add rows</button>
            </div>
        </div>
    </div>
</div>

<template id="rowTpl">
    <tr>
        <td class="text-muted small row-no"></td>
        <td class="text-nowrap row-actions">
            <button type="button" class="btn btn-sm btn-light" data-dup title="Duplicate row"><i class="bi bi-copy"></i></button>
            <button type="button" class="btn btn-sm btn-light text-danger" data-del title="Remove row"><i class="bi bi-trash"></i></button>
        </td>
        <td><select class="form-select form-select-sm" data-f="day">@foreach(Days::codes() as $d)<option value="{{ $d }}">{{ Days::short($d) }}</option>@endforeach</select></td>
        <td><select class="form-select form-select-sm" data-slot><option value="">Custom</option>@foreach($slotList as $s)<option value="{{ $s['start'] }}|{{ $s['end'] }}">{{ str_replace('Evening ', 'Eve ', $s['label']) }}</option>@endforeach</select></td>
        <td><input type="time" class="form-control form-control-sm" data-f="start_time"></td>
        <td><input type="time" class="form-control form-control-sm" data-f="end_time"></td>
        <td><select class="form-select form-select-sm" data-f="room_id"><option value="">Choose room…</option>@foreach($roomList as $r)<option value="{{ $r['id'] }}">{{ $r['label'] }}</option>@endforeach</select></td>
        <td><input type="text" class="form-control form-control-sm text-uppercase" data-f="course_code" placeholder="CSE 1101"></td>
        <td><input type="text" class="form-control form-control-sm text-uppercase" data-f="section" placeholder="1A"></td>
        <td><input type="text" class="form-control form-control-sm text-uppercase" data-f="faculty" placeholder="RUM"></td>
        <td><select class="form-select form-select-sm mb-1" data-f="class_type"><option value="theory">Theory</option><option value="lab">Lab</option></select><select class="form-select form-select-sm" data-f="week_pattern"><option value="all">Weekly</option><option value="odd">Odd wk</option><option value="even">Even wk</option></select></td>
        <td class="status small"><span class="text-muted">—</span></td>
    </tr>
</template>
@endsection

@push('scripts')
<script>
(() => {
    const ROOMS = @json($roomList);
    const SLOTS = @json($slotList);
    const START = @json(array_values($startRows));
    const ERRORS = @json($errors->getMessages());
    const URL_CHECK = @json(route('schedules.check'));
    const URL_ROOMS = @json(route('schedules.room-options'));
    const CSRF = document.querySelector('meta[name=csrf-token]').content;
    const FIELDS = ['day', 'start_time', 'end_time', 'room_id', 'course_code', 'section', 'faculty', 'class_type', 'week_pattern'];
    const tbody = document.getElementById('rows');
    const tpl = document.getElementById('rowTpl');
    const $ = id => document.getElementById(id);

    const get = tr => Object.fromEntries(FIELDS.map(f => [f, tr.querySelector(`[data-f="${f}"]`).value]));
    const set = (tr, data) => {
        FIELDS.forEach(f => { if (data[f] !== undefined && data[f] !== null) tr.querySelector(`[data-f="${f}"]`).value = String(data[f]).slice(0, f.endsWith('_time') ? 5 : 99); });
        syncSlot(tr);
    };
    const syncSlot = tr => {
        const d = get(tr);
        tr.querySelector('[data-slot]').value = SLOTS.some(s => s.start === d.start_time && s.end === d.end_time) ? `${d.start_time}|${d.end_time}` : '';
    };
    const renumber = () => {
        [...tbody.rows].forEach((tr, i) => {
            tr.querySelector('.row-no').textContent = i + 1;
            FIELDS.forEach(f => tr.querySelector(`[data-f="${f}"]`).name = `rows[${i}][${f}]`);
        });
        $('rowCount').textContent = tbody.rows.length;
    };

    function addRow(data = {}, after = null) {
        const tr = tpl.content.firstElementChild.cloneNode(true);
        const last = tbody.rows[tbody.rows.length - 1];
        const defaults = last ? { day: get(last).day, class_type: get(last).class_type, week_pattern: get(last).week_pattern } : {};
        after ? after.after(tr) : tbody.appendChild(tr);
        set(tr, Object.assign({ class_type: 'theory', week_pattern: 'all' }, defaults, data));
        renumber();
        return tr;
    }

    // ---------- live room availability + clash check ----------
    const roomCache = new Map();
    async function refreshRooms(tr) {
        const d = get(tr);
        if (!d.day || !d.start_time || !d.end_time || d.end_time <= d.start_time) return;
        const q = new URLSearchParams({ semester_id: $('semester').value, department_id: $('department').value, day: d.day, start_time: d.start_time, end_time: d.end_time, week_pattern: d.week_pattern });
        const key = q.toString();
        if (!roomCache.has(key)) roomCache.set(key, fetch(URL_ROOMS + '?' + key, { headers: { Accept: 'application/json' } }).then(r => r.json()));
        const list = await roomCache.get(key);
        const sel = tr.querySelector('[data-f="room_id"]');
        const keep = sel.value;
        sel.innerHTML = '<option value="">Choose room…</option>';
        const groups = { own: 'Academic Program rooms', other: 'Other rooms' };
        for (const g of ['own', 'other']) {
            const og = document.createElement('optgroup');
            og.label = groups[g];
            list.filter(r => (g === 'own') === r.own).forEach(r => {
                const o = new Option(`${r.free ? '✓' : '✗'} ${r.label}${r.type === 'lab' ? ' · lab' : ''}${r.capacity ? ' · ' + r.capacity : ''}${r.free ? '' : ' — ' + r.busy_by}`, r.id);
                if (!r.free) o.className = 'text-danger';
                og.appendChild(o);
            });
            if (og.children.length) sel.appendChild(og);
        }
        sel.value = keep;
    }

    let timer;
    const scheduleCheck = () => { clearTimeout(timer); timer = setTimeout(checkAll, 350); };
    async function checkAll() {
        const rows = [...tbody.rows].map(get);
        let res;
        try {
            res = await fetch(URL_CHECK, {
                method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': CSRF },
                body: JSON.stringify({ semester_id: $('semester').value, department_id: $('department').value, rows }),
            }).then(r => r.json());
        } catch { return; }
        let ok = 0, bad = 0, warn = 0;
        [...tbody.rows].forEach((tr, i) => {
            const c = res.rows[i], cell = tr.querySelector('.status');
            tr.classList.remove('row-bad', 'row-warn');
            if (!c) { cell.innerHTML = '<span class="text-muted">—</span>'; return; }
            const w = [...c.faculty, ...c.section];
            if (c.room.length) {
                bad++; tr.classList.add('row-bad');
                cell.innerHTML = `<span class="text-danger status-tip" data-bs-toggle="tooltip" title="${[...c.room, ...w].join(' • ').replace(/"/g, '&quot;')}"><i class="bi bi-x-circle-fill"></i> Taken</span>`;
            } else if (w.length) {
                warn++; tr.classList.add('row-warn');
                cell.innerHTML = `<span class="text-warning-emphasis status-tip" data-bs-toggle="tooltip" title="${w.join(' • ').replace(/"/g, '&quot;')}"><i class="bi bi-exclamation-triangle-fill text-warning"></i> ${c.faculty.length ? 'Teacher' : 'Section'}</span>`;
            } else {
                ok++; cell.innerHTML = '<span class="text-success"><i class="bi bi-check-circle-fill"></i> OK</span>';
            }
        });
        tbody.querySelectorAll('.status-tip').forEach(el => bootstrap.Tooltip.getOrCreateInstance(el));
        $('sumOk').textContent = ok + ' ok';
        $('sumBad').textContent = bad + ' room ' + (bad === 1 ? 'clash' : 'clashes');
        $('sumWarn').textContent = warn + (warn === 1 ? ' warning' : ' warnings');
    }

    // ---------- events ----------
    tbody.addEventListener('change', e => {
        const tr = e.target.closest('tr');
        if (e.target.matches('[data-slot]') && e.target.value) {
            const [s, en] = e.target.value.split('|');
            set(tr, { start_time: s, end_time: en });
        }
        if (e.target.matches('[data-slot], [data-f=day], [data-f=start_time], [data-f=end_time], [data-f=week_pattern]')) {
            if (e.target.matches('[data-f$=_time]')) syncSlot(tr);
            refreshRooms(tr);
        }
        scheduleCheck();
    });
    tbody.addEventListener('input', e => { if (e.target.matches('[data-f=faculty], [data-f=section], [data-f=course_code]')) scheduleCheck(); });
    tbody.addEventListener('click', e => {
        const tr = e.target.closest('tr');
        if (e.target.closest('[data-dup]')) { const n = addRow(get(tr), tr); refreshRooms(n); scheduleCheck(); }
        if (e.target.closest('[data-del]')) { if (tbody.rows.length > 1) { tr.remove(); renumber(); } else { set(tr, { start_time: '', end_time: '', room_id: '', course_code: '', section: '', faculty: '' }); } scheduleCheck(); }
    });
    document.querySelectorAll('[data-add]').forEach(b => b.addEventListener('click', () => {
        for (let i = 0; i < +b.dataset.add; i++) addRow();
        tbody.rows[tbody.rows.length - +b.dataset.add].querySelector('[data-slot]').focus();
    }));
    ['semester', 'department'].forEach(id => $(id).addEventListener('change', () => { roomCache.clear(); [...tbody.rows].forEach(refreshRooms); scheduleCheck(); }));

    // ---------- paste from Excel ----------
    const norm = s => String(s || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
    const roomIndex = {};
    ROOMS.forEach(r => {
        const b = r.building === 'BASEMENT' ? 'MB' : r.building;
        [r.label, r.number + b, b + r.number, r.number].forEach(k => { roomIndex[norm(k)] ??= r.id; });
    });
    const DAY = { SAT: 'SAT', SUN: 'SUN', MON: 'MON', TUE: 'TUE', WED: 'WED', THU: 'THU', FRI: 'FRI' };
    const parseTime = t => {
        const m = String(t || '').trim().match(/^(\d{1,2})[:.](\d{2})\s*(AM|PM)?$/i);
        if (!m) return '';
        let h = +m[1]; const ap = (m[3] || '').toUpperCase();
        if (ap === 'PM' && h < 12) h += 12; if (ap === 'AM' && h === 12) h = 0;
        if (!ap && h >= 1 && h <= 7) h += 12; // 1:00–7:59 without AM/PM = afternoon (university hours)
        return String(h).padStart(2, '0') + ':' + m[2];
    };
    $('pasteGo').addEventListener('click', () => {
        const lines = $('pasteBox').value.split(/\r?\n/).filter(l => l.trim());
        const out = [], bad = [];
        lines.forEach((line, n) => {
            const c = line.includes('\t') ? line.split('\t') : line.split(/\s*,\s*/);
            const day = DAY[norm(c[0]).slice(0, 3)];
            let start = parseTime(c[1]), end = parseTime(c[2]);
            const slot = SLOTS.find(s => norm(s.label) === norm(c[1]));
            if (slot) { start = slot.start; end = slot.end; }
            const room = roomIndex[norm(c[3])];
            if (!day || !start || !end || !c[4]) { if (n || day) bad.push(n + 1); return; }
            const type = /lab/i.test(c[7] || '') ? 'lab' : 'theory';
            const wk = /odd/i.test(c[8] || '') ? 'odd' : /even/i.test(c[8] || '') ? 'even' : 'all';
            out.push({ day, start_time: start, end_time: end, room_id: room || '', course_code: (c[4] || '').trim(), section: (c[5] || '').trim(), faculty: (c[6] || '').trim(), class_type: type, week_pattern: wk, _roomMissing: c[3] && !room ? c[3] : null });
        });
        if (!out.length) { $('pasteMsg').innerHTML = '<span class="text-danger">No rows could be read. Check the column order.</span>'; return; }
        if ($('pasteReplace').checked || (tbody.rows.length === 1 && !get(tbody.rows[0]).course_code)) tbody.innerHTML = '';
        out.forEach(r => refreshRooms(addRow(r)));
        const missing = out.filter(r => r._roomMissing).map(r => r._roomMissing);
        bootstrap.Modal.getInstance($('pasteModal')).hide();
        $('pasteBox').value = '';
        scheduleCheck();
        if (bad.length || missing.length) alert(`${out.length} rows added.` + (bad.length ? `\nSkipped line(s): ${bad.join(', ')}` : '') + (missing.length ? `\nRooms not found (choose them in the grid): ${[...new Set(missing)].join(', ')}` : ''));
    });

    // ---------- start ----------
    START.forEach(r => addRow(r));
    Object.entries(ERRORS).forEach(([k, msgs]) => {
        const m = k.match(/^rows\.(\d+)\.(\w+)$/);
        const el = m && tbody.rows[+m[1]]?.querySelector(`[data-f="${m[2]}"]`);
        if (el) { el.classList.add('is-invalid'); el.title = msgs[0]; }
    });
    [...tbody.rows].forEach(refreshRooms);
    scheduleCheck();
})();
</script>
@endpush
