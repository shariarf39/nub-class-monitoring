@extends('layouts.app')
@section('title', 'Class cancellations')
@section('content')
@php use App\Models\ClassCancellation; @endphp

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
    <div>
        <div class="eyebrow mb-1">{{ $semester?->name }}</div>
        <h3 class="page-title">Class cancellations</h3>
        <div class="page-sub">Classes that do not run on a given date. Their rooms are free in those slots on those dates.</div>
    </div>
    <a href="{{ route('cancellations.create') }}" class="btn btn-danger btn-sm"><i class="bi bi-calendar-x me-1"></i>Cancel a class</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3"><div class="kpi"><span class="kpi-icon rose"><i class="bi bi-calendar-x"></i></span>
        <div class="label">Cancelled classes</div><div class="value">{{ $summary['total'] }}</div><div class="hint">matching the filters</div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi"><span class="kpi-icon amber"><i class="bi bi-hourglass-split"></i></span>
        <div class="label">Upcoming</div><div class="value">{{ $summary['upcoming'] }}</div><div class="hint">today or later</div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi"><span class="kpi-icon green"><i class="bi bi-door-open"></i></span>
        <div class="label">Room hours freed</div><div class="value">{{ $summary['hours'] }}</div><div class="hint">available for booking</div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi"><span class="kpi-icon violet"><i class="bi bi-chat-square-text"></i></span>
        <div class="label">Most common reason</div><div class="value" style="font-size:1.1rem">{{ $summary['top_reason'] ? ClassCancellation::REASONS[$summary['top_reason']] : '—' }}</div></div></div>
</div>

<div class="card mb-3">
    <div class="card-body py-2">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-sm-4 col-lg-3">
                <label class="form-label">Academic Program</label>
                <select name="department_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach($departments as $d)<option value="{{ $d->id }}" @selected(request('department_id') == $d->id)>{{ $d->code }}</option>@endforeach
                </select>
            </div>
            <div class="col-sm-4 col-lg-3">
                <label class="form-label">When</label>
                <select name="when" class="form-select form-select-sm">
                    <option value="">Any date</option>
                    <option value="upcoming" @selected(request('when') === 'upcoming')>Upcoming</option>
                    <option value="past" @selected(request('when') === 'past')>Past</option>
                </select>
            </div>
            <div class="col-sm-4 col-lg-3">
                <label class="form-label">Reason</label>
                <select name="reason" class="form-select form-select-sm">
                    <option value="">Any reason</option>
                    @foreach(ClassCancellation::REASONS as $k => $l)<option value="{{ $k }}" @selected(request('reason') === $k)>{{ $l }}</option>@endforeach
                </select>
            </div>
            <div class="col-auto"><button class="btn btn-primary btn-sm">Filter</button></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Date</th><th>Time</th><th>Class</th><th>Room</th><th>Academic Program</th><th>Reason</th><th>By</th><th></th></tr></thead>
            <tbody>
            @forelse($cancellations as $x)
                @php $c = $x->classSchedule; @endphp
                <tr>
                    <td class="text-nowrap"><div class="fw-semibold">{{ $x->date->format('d M Y') }}</div><div class="small text-muted">{{ $x->date->format('l') }}</div></td>
                    <td class="text-nowrap">{{ $c?->timeRange() }}</td>
                    <td><span class="fw-semibold">{{ $c?->course_code }}</span> <span class="text-muted">{{ $c?->section }}</span><div class="small text-muted">{{ $c?->faculty }}</div></td>
                    <td class="text-nowrap"><a href="{{ route('timetable', ['date' => $x->date->toDateString()]) }}">{{ $x->room?->label() }}</a></td>
                    <td>{!! $x->department->badge() !!}</td>
                    <td>{{ $x->reasonLabel() }}@if($x->note)<div class="small text-muted text-truncate" style="max-width:260px" title="{{ $x->note }}">{{ $x->note }}</div>@endif</td>
                    <td class="small text-muted">{{ $x->canceller?->name }}<div>{{ $x->created_at->format('d M, H:i') }}</div></td>
                    <td class="text-end">
                        @if(auth()->user()->canManageDepartment($x->department_id))
                            <form method="POST" action="{{ route('cancellations.destroy', $x) }}" onsubmit="return confirm('Restore this class on {{ $x->date->format('d M') }}?')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-light text-nowrap"><i class="bi bi-arrow-counterclockwise me-1"></i>Restore</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted py-5"><i class="bi bi-calendar-check fs-3 d-block mb-2"></i>No cancelled classes.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($cancellations->hasPages())<div class="card-footer">{{ $cancellations->links() }}</div>@endif
</div>
@endsection
