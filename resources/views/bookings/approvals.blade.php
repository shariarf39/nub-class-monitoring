@extends('layouts.app')
@section('title', 'Approvals')
@section('content')
<h3 class="page-title"><i class="bi bi-inbox text-primary"></i> Waiting for my approval</h3>
<p class="page-sub">Oldest first. A request can only be approved when no earlier request for the same room and time is still waiting (first come, first served). Approving one automatically rejects the later overlapping requests.</p>
<div class="card">
    <div class="card-body p-0">
        <table class="table table-hover mb-0 align-middle">
            <thead class="table-light"><tr><th>#</th><th>Requested</th><th>Room</th><th>Date &amp; time</th><th>Program</th><th>Purpose / title</th><th>Step</th><th class="text-end">Decision</th></tr></thead>
            @forelse($pending as $b)
                <tr>
                    <td><a href="{{ route('bookings.show', $b) }}">#{{ $b->id }}</a></td>
                    <td><small>{{ $b->created_at->format('d M H:i') }}<br>{{ $b->requester?->name }}</small></td>
                    <td>{{ $b->room->label() }}</td>
                    <td>{{ $b->date->format('D d M') }}<br><small>{{ $b->timeRange() }}</small></td>
                    <td>{!! $b->department->badge() !!}</td>
                    <td>{{ $b->purposeLabel() }}<br><small class="text-muted">{{ Str::limit($b->title, 50) }}</small></td>
                    <td><span class="badge bg-{{ $b->statusColor() }}">{{ $b->status === 'pending_acad' ? 'ACAD' : 'Academic Program' }}</span>
                        @if($b->queueAhead)<br><span class="badge bg-light text-dark border">{{ $b->queueAhead }} ahead in queue</span>@endif</td>
                    <td class="text-end text-nowrap">
                        <form method="POST" action="{{ route('bookings.approve', $b) }}" class="d-inline">@csrf
                            <button class="btn btn-sm btn-success" @disabled($b->queueAhead) title="{{ $b->queueAhead ? 'An earlier request must be decided first' : '' }}"><i class="bi bi-check-lg"></i> Approve</button></form>
                        <button class="btn btn-sm btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#rej{{ $b->id }}"><i class="bi bi-x-lg"></i></button>
                        <div class="collapse mt-1" id="rej{{ $b->id }}">
                            <form method="POST" action="{{ route('bookings.reject', $b) }}" class="d-flex gap-1">@csrf
                                <input name="reason" class="form-control form-control-sm" placeholder="Reason" required>
                                <button class="btn btn-sm btn-danger">Reject</button></form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-muted p-3"><i class="bi bi-check-circle text-success"></i> Nothing is waiting for you.</td></tr>
            @endforelse
        </table>
    </div>
</div>
@endsection
