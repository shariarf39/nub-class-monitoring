@extends('layouts.app')
@section('title', 'Bookings')
@section('content')
@use(App\Models\Booking)
<div class="d-flex justify-content-between align-items-end mb-3">
    <h3 class="page-title"><i class="bi bi-bookmark-check text-primary"></i> Room bookings</h3>
    <a href="{{ route('bookings.create') }}" class="btn btn-success btn-sm"><i class="bi bi-bookmark-plus"></i> Book a room</a>
</div>
<form class="card mb-3" method="GET">
    <div class="card-body py-2 row g-2 align-items-end">
        <div class="col-auto"><label class="form-label small mb-0">Status</label>
            <select name="status" class="form-select form-select-sm"><option value="">Any</option>
                @foreach(Booking::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach</select></div>
        <div class="col-auto"><label class="form-label small mb-0">When</label>
            <select name="when" class="form-select form-select-sm">
                <option value="upcoming">Today &amp; upcoming</option>
                <option value="past" @selected(request('when') === 'past')>Past</option></select></div>
        <div class="col-auto"><button class="btn btn-primary btn-sm">Filter</button></div>
    </div>
</form>
<div class="card">
    <div class="card-body p-0">
        <table class="table table-sm table-hover mb-0 align-middle">
            <thead class="table-light"><tr><th>#</th><th>Date</th><th>Time</th><th>Room</th><th>Program</th><th>Purpose</th><th>Title</th><th>Started by</th><th>Status</th></tr></thead>
            @forelse($bookings as $b)
                <tr>
                    <td><a href="{{ route('bookings.show', $b) }}">#{{ $b->id }}</a></td>
                    <td>{{ $b->date->format('D d M Y') }}</td>
                    <td>{{ $b->timeRange() }}</td>
                    <td>{{ $b->room->label() }}</td>
                    <td>{!! $b->department->badge() !!}</td>
                    <td>{{ $b->purposeLabel() }}</td>
                    <td>{{ Str::limit($b->title, 40) }}</td>
                    <td><small>{{ $b->initiated_by === 'acad' ? 'ACAD' : 'Academic Program' }}</small></td>
                    <td><span class="badge bg-{{ $b->statusColor() }}">{{ $b->statusLabel() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-muted p-3">No bookings.</td></tr>
            @endforelse
        </table>
    </div>
</div>
<div class="mt-3">{{ $bookings->links() }}</div>
@endsection
