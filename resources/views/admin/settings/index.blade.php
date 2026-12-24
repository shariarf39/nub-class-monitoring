@extends('layouts.app')
@section('title', 'Counting hours')
@section('content')
<div class="mb-3">
    <h3 class="page-title"><i class="bi bi-hourglass-bottom text-primary"></i> Counting hours</h3>
    <div class="page-sub">How late the evening programmes' Friday is counted in room capacity and idle figures. Only Super Admin can change this.</div>
</div>

<form method="POST" action="{{ route('admin.settings.save') }}" class="card" style="max-width: 46rem">
    @csrf
    <div class="card-header">Evening programmes (Friday): count room-slots until</div>
    <div class="card-body">
        @foreach($options as $value => $label)
            <div class="form-check mb-2">
                <input class="form-check-input" type="radio" name="evening_count_until" id="eu{{ $loop->index }}" value="{{ $value }}" @checked($eveningUntil === $value)>
                <label class="form-check-label" for="eu{{ $loop->index }}">
                    <b>{{ $label }}</b>@if($value === \App\Support\Hours::EVENING_UNTIL_DEFAULT) <span class="badge bg-light text-dark border ms-1">default</span>@endif
                </label>
            </div>
        @endforeach
        <div class="small text-muted mt-3">
            <ul class="mb-0 ps-3">
                <li>Friday slots up to this time are counted: a free room there is idle.</li>
                <li>A Friday slot after it counts only when a class is held (as used, never as idle). Saturday – Thursday after 5:20 PM is always counted this way.</li>
                <li>Day shift (Saturday – Thursday, 8:00 AM – 5:20 PM) is not affected. Routines, free-room search and bookings are not affected.</li>
            </ul>
        </div>
    </div>
    <div class="card-footer bg-white"><button class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1"></i>Save</button></div>
</form>
@endsection
