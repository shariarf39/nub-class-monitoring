@extends('layouts.app')
@section('title', 'Import #'.$import->id)
@section('content')
<div class="d-flex justify-content-between align-items-end mb-3">
    <div>
        <h3 class="page-title">Upload #{{ $import->id }} — {{ $import->filename }}</h3>
        <div class="page-sub">{!! $import->department->badge() !!} {{ $import->semester->name }} · layout: {{ $import->format }} · {{ $import->created_at->format('d M Y H:i') }}</div>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('timetable', ['department_id' => $import->department_id]) }}" class="btn btn-outline-primary btn-sm">View in timetable</a>
        <a href="{{ route('imports.index') }}" class="btn btn-light btn-sm">All uploads</a>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-3"><div class="kpi accent"><div class="label">Classes imported</div><div class="value text-success">{{ $import->rows_imported }}</div></div></div>
    <div class="col-md-3"><div class="kpi"><div class="label">Cells skipped</div><div class="value {{ $import->rows_skipped ? 'text-warning' : '' }}">{{ $import->rows_skipped }}</div></div></div>
    <div class="col-md-6"><div class="kpi"><div class="label">Notes</div><div class="value">{{ count($import->warnings ?? []) }}</div><div class="hint">room clashes, unknown rooms, unreadable cells</div></div></div>
</div>

@if($import->warnings)
<div class="card mb-3">
    <div class="card-header">Import notes — please review</div>
    <div class="card-body" style="max-height:300px;overflow:auto">
        <ul class="small mb-0">@foreach($import->warnings as $w)<li>{{ $w }}</li>@endforeach</ul>
    </div>
</div>
@endif

<div class="card">
    <div class="card-header">Imported classes</div>
    <div class="card-body p-0">
        <table class="table table-sm table-striped mb-0">
            <thead><tr><th>Day</th><th>Time</th><th>Room</th><th>Course</th><th>Section</th><th>Faculty</th><th>Type</th></tr></thead>
            @foreach($schedules as $c)
                <tr><td>{{ $c->dayName() }}</td><td>{{ $c->timeRange() }}</td><td>{{ $c->room->label() }}</td><td>{{ $c->course_code }}</td><td>{{ $c->section }}</td><td>{{ $c->faculty }}</td><td>{{ $c->class_type }}{{ $c->week_pattern !== 'all' ? ' · '.$c->week_pattern : '' }}</td></tr>
            @endforeach
        </table>
    </div>
</div>
<div class="mt-3">{{ $schedules->links() }}</div>
@endsection
