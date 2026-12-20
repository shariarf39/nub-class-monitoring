@extends('layouts.app')
@section('title', 'User')
@section('content')
<div class="row justify-content-center"><div class="col-lg-7">
<h3 class="page-title mb-3">{{ $user->exists ? 'Edit '.$user->name : 'Add user' }}</h3>
<form method="POST" action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}" class="card">
    @csrf @if($user->exists) @method('PUT') @endif
    @php($selected = old('departments', $user->exists ? $user->departments->pluck('id')->all() : []))
    <div class="card-body row g-3">
        <div class="col-md-6"><label class="form-label">Name</label><input name="name" value="{{ old('name', $user->name) }}" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="email" value="{{ old('email', $user->email) }}" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label">Role</label>
            <select name="role" class="form-select">@foreach(\App\Models\User::ROLES as $k => $v)<option value="{{ $k }}" @selected(old('role', $user->role) === $k)>{{ $v }}</option>@endforeach</select></div>
        <div class="col-md-6"><label class="form-label">Designation</label><input name="designation" value="{{ old('designation', $user->designation) }}" class="form-control" placeholder="Head, Dept. of CSE"></div>
        <div class="col-md-6"><label class="form-label">Phone</label><input name="phone" value="{{ old('phone', $user->phone) }}" class="form-control"></div>
        <div class="col-12"><label class="form-label">Departments <small class="text-muted">(for Department Heads / Coordinators)</small></label>
            <div class="d-flex flex-wrap gap-2">
                @foreach($departments as $d)
                    <label class="border rounded px-2 py-1"><input type="checkbox" name="departments[]" value="{{ $d->id }}" @checked(in_array($d->id, $selected))> {!! $d->badge() !!}</label>
                @endforeach
            </div></div>
        <div class="col-md-6"><label class="form-label">Password {{ $user->exists ? '(leave blank to keep)' : '' }}</label><input type="password" name="password" class="form-control" {{ $user->exists ? '' : 'required' }} autocomplete="new-password"></div>
        <div class="col-md-6"><label class="form-label">Confirm password</label><input type="password" name="password_confirmation" class="form-control" autocomplete="new-password"></div>
        <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked(old('is_active', $user->is_active))><label for="act" class="form-check-label">Account active</label></div>
    </div>
    <div class="card-footer bg-white text-end"><a href="{{ route('admin.users.index') }}" class="btn btn-light">Cancel</a> <button class="btn btn-primary">Save</button></div>
</form>
</div></div>
@endsection
