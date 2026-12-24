@extends('layouts.app')
@section('title', 'Academic Programs')
@section('content')
<div class="d-flex justify-content-between align-items-end mb-3">
    <div><h3 class="page-title">Academic Programs &amp; colour codes</h3><div class="page-sub">Each program's colour is used in the timetable and reports.</div></div>
    <a href="{{ route('admin.departments.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Add program</a>
</div>
<div class="card"><div class="card-body p-0">
<table class="table table-hover mb-0 align-middle">
    <thead class="table-light"><tr><th>Code</th><th>Name</th><th>Shift</th><th>Colour</th><th class="text-end">Classes</th><th class="text-end">Admins</th><th></th></tr></thead>
    @foreach($departments as $d)
        <tr>
            <td>{!! $d->badge() !!}</td><td>{{ $d->name }}</td><td>{{ ucfirst($d->shift) }}</td><td><code>{{ $d->color }}</code></td>
            <td class="text-end">{{ $d->schedules_count }}</td><td class="text-end">{{ $d->users_count }}</td>
            <td class="text-end text-nowrap">
                <a href="{{ route('admin.departments.edit', $d) }}" class="btn btn-sm btn-outline-secondary py-0"><i class="bi bi-pencil"></i></a>
                <form method="POST" action="{{ route('admin.departments.destroy', $d) }}" class="d-inline" onsubmit="return confirm('Delete program?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger py-0"><i class="bi bi-trash"></i></button></form>
            </td>
        </tr>
    @endforeach
</table>
</div></div>
@endsection
