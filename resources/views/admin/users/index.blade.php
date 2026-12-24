@extends('layouts.app')
@section('title', 'Users')
@section('content')
<div class="d-flex justify-content-between align-items-end mb-3">
    <div><h3 class="page-title">Users</h3><div class="page-sub">Super Admin, Honorable VC, Dean of the Faculties, Heads / Coordinators and ACAD.</div></div>
    <a href="{{ route('admin.users.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-person-plus"></i> Add user</a>
</div>
<div class="card"><div class="card-body p-0">
<table class="table table-hover mb-0 align-middle">
    <thead class="table-light"><tr><th>Name</th><th>Email</th><th>Role</th><th>Academic Programs</th><th>Status</th><th></th></tr></thead>
    @foreach($users as $u)
        <tr>
            <td class="fw-semibold">{{ $u->name }}<br><small class="text-muted">{{ $u->designation }}</small></td>
            <td>{{ $u->email }}</td>
            <td>{{ $u->roleLabel() }}</td>
            <td>@foreach($u->departments as $d){!! $d->badge() !!} @endforeach</td>
            <td>{!! $u->is_active ? '<span class="badge bg-success">active</span>' : '<span class="badge bg-secondary">disabled</span>' !!}</td>
            <td class="text-end text-nowrap">
                <a href="{{ route('admin.users.edit', $u) }}" class="btn btn-sm btn-outline-secondary py-0"><i class="bi bi-pencil"></i></a>
                @if($u->id !== auth()->id())
                <form method="POST" action="{{ route('admin.users.destroy', $u) }}" class="d-inline" onsubmit="return confirm('Delete user?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger py-0"><i class="bi bi-trash"></i></button></form>
                @endif
            </td>
        </tr>
    @endforeach
</table>
</div></div>
@endsection
