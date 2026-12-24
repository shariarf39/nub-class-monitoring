@extends('layouts.app')
@section('title', 'Cancel classes')
@section('content')
@php use App\Models\ClassCancellation; use App\Support\Days; @endphp

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
    <div>
        <div class="eyebrow mb-1">{{ $semester->name }}</div>
        <h3 class="page-title">Cancel a class</h3>
        <div class="page-sub">A cancelled class is removed from that date only. Its room shows as <strong>free</strong> in that slot and can be booked.</div>
    </div>
    <a href="{{ route('cancellations.index') }}" class="btn btn-light btn-sm"><i class="bi bi-list-ul me-1"></i>All cancellations</a>
</div>

<div class="card mb-3">
    <div class="card-body">
        <div class="d-flex align-items-center gap-2 mb-3">
            <span class="step-dot">1</span><span class="fw-semibold">Choose the date and program</span>
        </div>
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-sm-4 col-lg-3">
                <label class="form-label">Date</label>
                <input type="date" name="date" value="{{ $date->toDateString() }}" min="{{ $semester->start_date->toDateString() }}" max="{{ $semester->end_date->toDateString() }}" class="form-control">
            </div>
            <div class="col-sm-5 col-lg-4">
                <label class="form-label">Academic Program</label>
                <select name="department_id" class="form-select">
                    @if(auth()->user()->hasGlobalAccess())
                        <option value="all" @selected($deptId === 'all')>All programs (e.g. a holiday)</option>
                    @endif
                    @foreach($departments as $d)
                        <option value="{{ $d->id }}" @selected($deptId === $d->id)>{{ $d->code }} — {{ $d->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto"><button class="btn btn-outline-primary"><i class="bi bi-arrow-repeat me-1"></i>Show classes</button></div>
        </form>
    </div>
</div>

<form method="POST" action="{{ route('cancellations.store') }}">
    @csrf
    <input type="hidden" name="date" value="{{ $date->toDateString() }}">
    <div class="card mb-3">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex align-items-center gap-2"><span class="step-dot">2</span>
                <span>Tick the classes that will not run on <strong>{{ $date->format('l, d M Y') }}</strong>
                    <span class="badge text-bg-light border ms-1">week {{ $semester->weekNumber($date) }} · {{ $semester->weekParity($date) }}</span></span>
            </div>
            @if($classes->isNotEmpty())
                <div class="d-flex align-items-center gap-3">
                    <div class="input-icon"><i class="bi bi-funnel"></i><input type="search" id="rowFilter" class="form-control form-control-sm" placeholder="Filter course, faculty, room…" style="width:230px"></div>
                    <div class="form-check mb-0"><input class="form-check-input" type="checkbox" id="checkAll"><label class="form-check-label small" for="checkAll">Select all shown</label></div>
                </div>
            @endif
        </div>
        @if(! $inSemester)
            <div class="card-body text-muted"><i class="bi bi-calendar-x me-1"></i>This date is outside {{ $semester->name }}.</div>
        @elseif($classes->isEmpty())
            <div class="card-body text-muted"><i class="bi bi-cup-hot me-1"></i>No classes run on this date for the chosen program.</div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th style="width:2.5rem"></th><th>Time</th><th>Course</th><th>Section</th><th>Faculty</th><th>Room</th><th>Academic Program</th><th></th></tr></thead>
                    <tbody>
                    @foreach($classes as $c)
                        @php $done = isset($already[$c->id]); @endphp
                        <tr class="{{ $done ? 'table-cancelled' : '' }}">
                            <td>
                                @if(! $done)
                                    <input class="form-check-input class-check" type="checkbox" name="class_ids[]" value="{{ $c->id }}" @checked($preset?->id === $c->id || in_array($c->id, old('class_ids', [])))>
                                @endif
                            </td>
                            <td class="text-nowrap">{{ $c->timeRange() }}</td>
                            <td class="fw-semibold">{{ $c->course_code }} @if($c->class_type === 'lab')<span class="badge text-bg-light border">lab</span>@endif</td>
                            <td>{{ $c->section }}</td>
                            <td>{{ $c->faculty }}</td>
                            <td class="text-nowrap">{{ $c->room?->label() }}</td>
                            <td>{!! $c->department->badge() !!}</td>
                            <td class="text-end">@if($done)<span class="badge text-bg-danger-subtle text-danger-emphasis"><i class="bi bi-x-circle me-1"></i>Cancelled · {{ $already[$c->id]->reasonLabel() }}</span>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @if($classes->isNotEmpty())
        <div class="card action-bar">
            <div class="card-body">
                <div class="d-flex align-items-center gap-2 mb-3"><span class="step-dot">3</span><span class="fw-semibold">Reason</span>
                    <span class="ms-auto small text-muted"><b id="selCount">0</b> selected</span></div>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Reason</label>
                        <select name="reason" class="form-select" required>
                            @foreach(ClassCancellation::REASONS as $k => $label)
                                <option value="{{ $k }}" @selected(old('reason') === $k)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">Note <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="text" name="note" value="{{ old('note') }}" maxlength="500" class="form-control" placeholder="e.g. Make-up class on Thursday 2:30 PM">
                    </div>
                </div>
                <div class="d-flex justify-content-end mt-3">
                    <button class="btn btn-danger"><i class="bi bi-calendar-x me-1"></i>Cancel selected classes</button>
                </div>
            </div>
        </div>
    @endif
</form>
@endsection

@push('scripts')
<script>
    const checks = () => [...document.querySelectorAll('.class-check')];
    const count = () => { const el = document.getElementById('selCount'); if (el) el.textContent = checks().filter(c => c.checked).length; };
    document.getElementById('checkAll')?.addEventListener('change', e => {
        checks().filter(c => c.closest('tr').style.display !== 'none').forEach(c => c.checked = e.target.checked);
        count();
    });
    document.addEventListener('change', e => { if (e.target.classList.contains('class-check')) count(); });
    document.getElementById('rowFilter')?.addEventListener('input', e => {
        const q = e.target.value.trim().toLowerCase();
        document.querySelectorAll('tbody tr').forEach(tr => tr.style.display = !q || tr.textContent.toLowerCase().includes(q) ? '' : 'none');
    });
    count();
</script>
@endpush
