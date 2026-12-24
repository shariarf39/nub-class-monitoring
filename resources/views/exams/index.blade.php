@extends('layouts.app')
@section('title', 'Exam routine')
@section('content')
@php
    use App\Models\ExamSchedule;
    $u = auth()->user();
    $typeLabel = ExamSchedule::TYPES[request('exam_type')] ?? null;
    $typeName = $typeLabel ? (preg_match('/exam|quiz|test/i', $typeLabel) ? $typeLabel : $typeLabel.' exam') : 'Exam';
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
    <div>
        <div class="eyebrow mb-1">{{ $semester?->name }}</div>
        <h3 class="page-title">{{ $typeName }} routine</h3>
        <div class="page-sub">Exams by date, time and room. A room used for an exam shows as busy in room search, the timetable and bookings.</div>
    </div>
    <div class="d-flex gap-2 d-print-none">
        @if($u->canEditSchedules())
            <a href="{{ route('exams.create', array_filter(['department_id' => request('department_id')])) }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Add exams</a>
        @endif
        <a href="{{ route('exams.export', request()->query()) }}" class="btn btn-light btn-sm"><i class="bi bi-file-earmark-excel me-1 text-success"></i>Excel</a>
        <button onclick="window.print()" class="btn btn-light btn-sm"><i class="bi bi-printer me-1"></i>Print</button>
    </div>
</div>

@if(session('warnings'))
    <div class="alert alert-warning"><i class="bi bi-exclamation-triangle-fill me-1"></i><b>Please check:</b>
        <ul class="mb-0 mt-1">@foreach(session('warnings') as $w)<li>{{ $w }}</li>@endforeach</ul>
    </div>
@endif

<form method="GET" class="card mb-3 d-print-none">
    <div class="card-body py-3">
        <div class="row g-2 align-items-end">
            <div class="col-sm-6 col-lg-2">
                <label class="form-label">Exam</label>
                <select name="exam_type" class="form-select form-select-sm">
                    <option value="">All types</option>
                    @foreach(ExamSchedule::TYPES as $k => $l)<option value="{{ $k }}" @selected(request('exam_type') === $k)>{{ $l }}</option>@endforeach
                </select>
            </div>
            <div class="col-sm-6 col-lg-3">
                <label class="form-label">Academic Program</label>
                <select name="department_id" class="form-select form-select-sm">
                    <option value="">All programs</option>
                    @foreach($departments as $d)<option value="{{ $d->id }}" @selected(request('department_id') == $d->id)>{{ $d->code }} — {{ $d->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-6 col-lg-2"><label class="form-label">From</label><input type="date" name="from" value="{{ request('from') }}" class="form-control form-control-sm"></div>
            <div class="col-6 col-lg-2"><label class="form-label">To</label><input type="date" name="to" value="{{ request('to') }}" class="form-control form-control-sm"></div>
            <div class="col-6 col-lg-1"><label class="form-label">Section</label><input name="section" value="{{ request('section') }}" class="form-control form-control-sm text-uppercase"></div>
            <div class="col-6 col-lg-2"><label class="form-label">Search</label><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Course / invigilator"></div>
            <div class="col-auto"><button class="btn btn-primary btn-sm">Filter</button></div>
        </div>
    </div>
</form>

<div class="row g-3 mb-3">
    <div class="col-6 col-xl-2"><div class="mini-stat"><div class="label">Exams</div><div class="value">{{ $summary['exams'] }}</div></div></div>
    <div class="col-6 col-xl-2"><div class="mini-stat"><div class="label">Room sittings</div><div class="value">{{ $summary['sittings'] }}</div></div></div>
    <div class="col-6 col-xl-2"><div class="mini-stat"><div class="label">Exam days</div><div class="value">{{ $summary['days'] }}</div></div></div>
    <div class="col-6 col-xl-2"><div class="mini-stat"><div class="label">Rooms used</div><div class="value">{{ $summary['rooms'] }}</div></div></div>
    <div class="col-6 col-xl-2"><div class="mini-stat"><div class="label">Students</div><div class="value">{{ number_format($summary['students']) }}</div></div></div>
    <div class="col-6 col-xl-2"><div class="mini-stat"><div class="label">Period</div><div class="value" style="font-size:1rem">{{ $summary['first'] ? $summary['first']->format('d M').' – '.$summary['last']->format('d M') : '—' }}</div></div></div>
</div>

@if($issues)
    <div class="card mb-3 border-warning-subtle">
        <div class="card-header"><i class="bi bi-exclamation-triangle-fill text-warning me-1"></i> {{ count($issues) }} {{ Str::plural('issue', count($issues)) }} to check</div>
        <ul class="list-group list-group-flush small">
            @foreach($issues as $i)
                <li class="list-group-item"><span class="badge text-bg-light border me-2">{{ ['room' => 'Room', 'capacity' => 'Capacity', 'invigilator' => 'Invigilator', 'section' => 'Section'][$i['type']] }}</span>{{ $i['text'] }}</li>
            @endforeach
        </ul>
    </div>
@endif

@forelse($byDate as $date => $list)
    @php
        $d = \Carbon\Carbon::parse($date);
        $nc = $list->pluck('course_code')->unique()->count();
        $nr = $list->pluck('room_id')->unique()->count();
    @endphp
    <div class="card mb-3 break-avoid exam-day">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span class="d-flex align-items-center gap-3">
                <span class="date-block"><span>{{ $d->format('M') }}</span><b>{{ $d->format('d') }}</b></span>
                <span><span class="fw-bold">{{ $d->format('l') }}</span><span class="text-muted fw-normal"> · {{ $d->format('d F Y') }}</span></span>
            </span>
            <span class="small text-muted fw-normal">{{ $nc }} {{ Str::plural('exam', $nc) }} · {{ $nr }} {{ Str::plural('room', $nr) }}</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Time</th><th>Course</th><th>Section</th><th>Academic Program</th><th>Room</th><th class="text-end">Students</th><th>Invigilators</th><th>Type</th><th class="d-print-none"></th></tr></thead>
                <tbody>
                @foreach($list as $x)
                    <tr>
                        <td class="text-nowrap fw-semibold">{{ $x->timeRange() }}</td>
                        <td><span class="fw-semibold">{{ $x->course_code }}</span>@if($x->course_title)<div class="small text-muted">{{ $x->course_title }}</div>@endif</td>
                        <td>{{ $x->section }}</td>
                        <td>{!! $x->department->badge() !!}</td>
                        <td class="text-nowrap">{{ $x->room?->label() }}@if($x->room?->capacity)<div class="small text-muted">{{ $x->room->capacity }} seats</div>@endif</td>
                        <td class="text-end {{ $x->room?->capacity && $x->students > $x->room->capacity ? 'text-danger fw-bold' : '' }}">{{ $x->students }}</td>
                        <td class="small">{{ $x->invigilators }}</td>
                        <td><span class="badge text-bg-light border">{{ $x->typeLabel() }}</span></td>
                        <td class="text-end d-print-none">
                            @if($u->canManageDepartment($x->department_id))
                                <form method="POST" action="{{ route('exams.destroy', $x) }}" onsubmit="return confirm('Remove this exam?')">
                                    @csrf @method('DELETE')<button class="btn btn-sm btn-light text-danger" title="Remove"><i class="bi bi-trash"></i></button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@empty
    <div class="card"><div class="card-body text-center text-muted py-5">
        <i class="bi bi-pencil-square fs-2 d-block mb-2"></i>No exams scheduled{{ request()->hasAny(['department_id', 'exam_type', 'from', 'to', 'section', 'q']) ? ' for these filters' : ' yet' }}.
        @if($u->canEditSchedules())<div class="mt-3"><a href="{{ route('exams.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Add exams</a></div>@endif
    </div></div>
@endforelse
@endsection
