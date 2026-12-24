@extends('layouts.app')
@section('title', 'Rooms')
@section('content')
<div class="d-flex justify-content-between align-items-end mb-3">
    <div><h3 class="page-title">Rooms &amp; labs</h3><div class="page-sub">{{ $rooms->count() }} rooms shown.</div></div>
    <div class="d-flex gap-2">
        <a href="{{ route('admin.allocations') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-diagram-3"></i> Academic Program allocation</a>
        <a href="{{ route('admin.rooms.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Add room</a>
    </div>
</div>
<div class="row g-3 mb-3">
    @foreach(\App\Support\RoomCode::BUILDINGS as $b => $label)
        <div class="col-md-4"><div class="kpi"><div class="label">{{ $label }}</div>
            <div class="value">{{ $summary->where('building', $b)->sum('n') }}</div>
            <div class="hint">{{ $summary->where('building', $b)->where('type', 'classroom')->sum('n') }} classrooms · {{ $summary->where('building', $b)->where('type', 'lab')->sum('n') }} labs · {{ number_format($summary->where('building', $b)->sum('seats')) }} seats</div></div></div>
    @endforeach
</div>
<form class="card mb-3" method="GET"><div class="card-body py-2 row g-2 align-items-end">
    @include('partials.filters', ['filters' => request()->only('building', 'type')])
    <div class="col-auto"><label class="form-label small mb-0">Search</label><input name="q" value="{{ request('q') }}" class="form-control form-control-sm"></div>
    <div class="col-auto"><button class="btn btn-primary btn-sm">Filter</button></div>
</div></form>
<div class="card"><div class="card-body p-0">
<table class="table table-sm table-hover mb-0 align-middle">
    <thead class="table-light"><tr><th>Room</th><th>Building</th><th>Floor</th><th>Type</th><th>Lab name / owner</th><th class="text-end">Seats</th><th class="text-end">Classes</th><th>Status</th><th></th></tr></thead>
    @foreach($rooms as $r)
        <tr class="{{ $r->is_active ? '' : 'text-muted' }}">
            <td class="fw-semibold"><a href="{{ route('rooms.show', $r) }}">{{ $r->label() }}</a></td>
            <td>{{ $r->building }}</td><td>{{ $r->floor }}</td><td>{{ $r->type }}</td>
            <td><small>{{ $r->lab_name }}</small> @if($r->ownerDepartment){!! $r->ownerDepartment->badge() !!}@endif</td>
            <td class="text-end {{ $r->capacity ? '' : 'text-danger' }}">{{ $r->capacity ?? 'not set' }}</td>
            <td class="text-end">{{ $r->schedules_count }}</td>
            <td>{!! $r->is_active ? '<span class="badge bg-success">active</span>' : '<span class="badge bg-secondary">inactive</span>' !!}
                @unless($r->in_capacity)<span class="badge bg-light text-dark border" title="Not counted in capacity or idle figures">not counted</span>@endunless</td>
            <td class="text-end text-nowrap">
                <a href="{{ route('admin.rooms.edit', $r) }}" class="btn btn-sm btn-outline-secondary py-0"><i class="bi bi-pencil"></i></a>
                <form method="POST" action="{{ route('admin.rooms.destroy', $r) }}" class="d-inline" onsubmit="return confirm('Delete room?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger py-0"><i class="bi bi-trash"></i></button></form>
            </td>
        </tr>
    @endforeach
</table>
</div></div>
@endsection
