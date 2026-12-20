@extends('layouts.app')
@section('title', 'Semesters')
@section('content')
<div class="d-flex justify-content-between align-items-end mb-3">
    <div><h3 class="page-title">Semesters</h3><div class="page-sub">Spring, Summer and Fall. The active semester is what everyone sees by default.</div></div>
    <a href="{{ route('admin.semesters.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> New semester</a>
</div>
<div class="card"><div class="card-body p-0">
<table class="table table-hover mb-0 align-middle">
    <thead class="table-light"><tr><th>Semester</th><th>Dates</th><th class="text-end">Classes</th><th class="text-end">Allocations</th><th class="text-end">Bookings</th><th>Status</th><th></th></tr></thead>
    @foreach($semesters as $s)
        <tr>
            <td class="fw-semibold">{{ $s->name }}</td>
            <td>{{ $s->start_date->format('d M Y') }} – {{ $s->end_date->format('d M Y') }}</td>
            <td class="text-end">{{ $s->schedules_count }}</td>
            <td class="text-end">{{ $s->allocations_count }}</td>
            <td class="text-end">{{ $s->bookings_count }}</td>
            <td>@if($s->is_active)<span class="badge bg-success">Active</span>@else
                <form method="POST" action="{{ route('admin.semesters.activate', $s) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-success py-0">Make active</button></form>@endif</td>
            <td class="text-end text-nowrap">
                <a href="{{ route('admin.semesters.edit', $s) }}" class="btn btn-sm btn-outline-secondary py-0"><i class="bi bi-pencil"></i></a>
                @unless($s->is_active)
                <form method="POST" action="{{ route('admin.semesters.destroy', $s) }}" class="d-inline" onsubmit="return confirm('Delete {{ $s->name }} with all its routines and bookings?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger py-0"><i class="bi bi-trash"></i></button></form>
                @endunless
            </td>
        </tr>
    @endforeach
</table>
</div></div>
@endsection
