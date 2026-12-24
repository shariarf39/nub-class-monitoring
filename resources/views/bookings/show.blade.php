@extends('layouts.app')
@section('title', 'Booking #'.$booking->id)
@section('content')
<div class="row justify-content-center">
<div class="col-lg-8">
<div class="d-flex justify-content-between align-items-end mb-3">
    <h3 class="page-title">Booking #{{ $booking->id }} <span class="badge bg-{{ $booking->statusColor() }} fs-6 align-middle">{{ $booking->statusLabel() }}</span></h3>
    <a href="{{ route('bookings.index') }}" class="btn btn-light btn-sm">All bookings</a>
</div>

@if($earlier->isNotEmpty())
    <div class="alert alert-warning"><i class="bi bi-hourglass-split"></i> {{ $earlier->count() }} earlier request(s) for the same room and time are ahead in the queue:
        @foreach($earlier as $e)<a href="{{ route('bookings.show', $e) }}">#{{ $e->id }}</a> @endforeach</div>
@endif

<div class="card mb-3">
    <div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-3">Room</dt><dd class="col-sm-9"><a href="{{ route('rooms.show', $booking->room) }}">{{ $booking->room->label() }}</a> · {{ $booking->room->capacity }} seats</dd>
            <dt class="col-sm-3">When</dt><dd class="col-sm-9">{{ $booking->date->format('l, d M Y') }} · {{ $booking->timeRange() }}</dd>
            <dt class="col-sm-3">For</dt><dd class="col-sm-9">{!! $booking->department->badge() !!} {{ $booking->department->name }}</dd>
            <dt class="col-sm-3">Purpose</dt><dd class="col-sm-9">{{ $booking->purposeLabel() }} — {{ $booking->title }}</dd>
            @if($booking->description)<dt class="col-sm-3">Details</dt><dd class="col-sm-9">{{ $booking->description }}</dd>@endif
            @if($booking->expected_attendees)<dt class="col-sm-3">People</dt><dd class="col-sm-9">{{ $booking->expected_attendees }}</dd>@endif
            <dt class="col-sm-3">Requested</dt><dd class="col-sm-9">{{ $booking->requester?->name }} ({{ $booking->initiated_by === 'acad' ? 'ACAD' : 'Academic Program' }}) · {{ $booking->created_at->format('d M Y H:i') }}</dd>
        </dl>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">Approval trail</div>
    <ul class="list-group list-group-flush">
        <li class="list-group-item">ACAD approval:
            @if($booking->acad_approved_at)<span class="text-success"><i class="bi bi-check-circle"></i> {{ $booking->acadApprover?->name }}, {{ $booking->acad_approved_at->format('d M H:i') }}</span>
            @else<span class="text-muted">waiting</span>@endif</li>
        @if($booking->initiated_by === 'acad')
            <li class="list-group-item">Academic Program approval:
                @if($booking->dept_approved_at)<span class="text-success"><i class="bi bi-check-circle"></i> {{ $booking->deptApprover?->name }}, {{ $booking->dept_approved_at->format('d M H:i') }}</span>
                @else<span class="text-muted">waiting</span>@endif</li>
        @endif
        @if($booking->status === 'rejected')
            <li class="list-group-item text-danger"><i class="bi bi-x-circle"></i> Rejected by {{ $booking->rejecter?->name }}: {{ $booking->rejection_reason }}</li>
        @endif
    </ul>
</div>

<div class="d-flex gap-2 justify-content-end">
    @if($canDecide)
        <form method="POST" action="{{ route('bookings.approve', $booking) }}">@csrf<button class="btn btn-success" @disabled($earlier->isNotEmpty())><i class="bi bi-check-lg"></i> Approve</button></form>
        <form method="POST" action="{{ route('bookings.reject', $booking) }}" class="d-flex gap-1">@csrf
            <input name="reason" class="form-control" placeholder="Reason for rejecting" required>
            <button class="btn btn-danger">Reject</button></form>
    @endif
    @if($canCancel)
        <form method="POST" action="{{ route('bookings.cancel', $booking) }}" onsubmit="return confirm('Cancel this booking?')">@csrf<button class="btn btn-outline-secondary">Cancel booking</button></form>
    @endif
</div>
</div>
</div>
@endsection
