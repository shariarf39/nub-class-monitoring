@extends('layouts.app')
@section('title', 'Activity log')
@section('content')
@php
    use App\Models\ActivityLog;
    $fieldName = fn ($k) => ucfirst(str_replace(['_id', '_'], ['', ' '], $k));
    $show = fn ($v) => $v === null || $v === '' ? '—' : (is_bool($v) ? ($v ? 'yes' : 'no') : (string) $v);
@endphp
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
        <h3 class="page-title"><i class="bi bi-activity text-primary"></i> Activity log</h3>
        <div class="page-sub">Who signed in and who changed what: classes, routine uploads, bookings, cancellations, exams, rooms, allocations, departments, users and semesters. Only Super Admin can see this page.</div>
    </div>
    <a href="{{ route('admin.activity.export', request()->query()) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-download me-1"></i>Export CSV</a>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-xl-3"><div class="kpi"><div class="label">Events today</div><div class="value">{{ number_format($stats['today']) }}</div><div class="hint">{{ $stats['users_today'] }} {{ Str::plural('user', $stats['users_today']) }} active</div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi"><div class="label">Changes today</div><div class="value">{{ number_format($stats['changes_today']) }}</div><div class="hint">created, changed, deleted, imported, approvals</div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi"><div class="label">Failed sign-ins today</div><div class="value {{ $stats['failed_today'] ? 'text-danger' : '' }}">{{ $stats['failed_today'] }}</div><div class="hint"><a href="{{ route('admin.activity', ['action' => 'login_failed', 'from' => today()->toDateString()]) }}">show them</a></div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi"><div class="label">Shown</div><div class="value">{{ number_format($logs->total()) }}</div><div class="hint">matching the filters</div></div></div>
</div>

<form method="GET" class="card filter-bar mb-3"><div class="card-body">
    <div class="row g-2 align-items-end">
        <div class="col-md-4 col-xl-3"><label class="form-label small mb-0">Search</label>
            <input type="search" name="q" value="{{ $f['q'] }}" class="form-control form-control-sm" placeholder="course, room, name, IP…"></div>
        <div class="col-md-2"><label class="form-label small mb-0">User</label>
            <select name="user_id" class="form-select form-select-sm"><option value="">Everyone</option>
                @foreach($users as $u)<option value="{{ $u->id }}" @selected($f['user_id'] === $u->id)>{{ $u->name }}</option>@endforeach
            </select></div>
        <div class="col-md-2"><label class="form-label small mb-0">Action</label>
            <select name="action" class="form-select form-select-sm"><option value="">All actions</option>
                @foreach(ActivityLog::ACTIONS as $k => [$label])<option value="{{ $k }}" @selected($f['action'] === $k)>{{ $label }}</option>@endforeach
            </select></div>
        <div class="col-md-2"><label class="form-label small mb-0">Item</label>
            <select name="subject" class="form-select form-select-sm"><option value="">Everything</option>
                @foreach(ActivityLog::SUBJECTS as $k => $label)<option value="{{ $k }}" @selected($f['subject'] === $k)>{{ $label }}</option>@endforeach
            </select></div>
        <div class="col-6 col-md-3 col-xl-auto"><label class="form-label small mb-0">From</label>
            <input type="date" name="from" value="{{ $f['from']?->toDateString() }}" class="form-control form-control-sm"></div>
        <div class="col-6 col-md-3 col-xl-auto"><label class="form-label small mb-0">To</label>
            <input type="date" name="to" value="{{ $f['to']?->toDateString() }}" class="form-control form-control-sm"></div>
        <div class="col-md-auto d-flex gap-1">
            <button class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1"></i>Apply</button>
            <a href="{{ route('admin.activity') }}" class="btn btn-light btn-sm" title="Clear"><i class="bi bi-x-lg"></i></a>
        </div>
    </div>
</div></form>

<div class="card"><div class="card-body p-0">
    <div class="table-responsive">
    <table class="table table-sm table-hover mb-0 align-middle activity-table">
        <thead class="table-light"><tr><th style="width:9.5rem">When</th><th style="width:13rem">Who</th><th style="width:8rem">Action</th><th>What</th><th style="width:8rem">IP</th></tr></thead>
        <tbody>
        @forelse($logs as $l)
            <tr>
                <td class="text-nowrap small"><span title="{{ $l->created_at->format('d M Y, H:i:s') }}">{{ $l->created_at->format('d M Y') }}<br><span class="text-muted">{{ $l->created_at->format('h:i:s A') }} · {{ $l->created_at->diffForHumans(short: true) }}</span></span></td>
                <td class="small">
                    @if($l->user_name)
                        <a href="{{ route('admin.activity', ['user_id' => $l->user_id]) }}" class="fw-semibold text-body">{{ $l->user_name }}</a>
                        <div class="text-muted">{{ \App\Models\User::ROLES[$l->user_role] ?? $l->user_role }}</div>
                    @else
                        <span class="text-muted">Not signed in</span>
                    @endif
                </td>
                <td><span class="badge text-bg-{{ $l->actionColor() }}">{{ $l->actionLabel() }}</span>
                    @if($l->subjectLabel())<div class="small text-muted mt-1">{{ $l->subjectLabel() }}</div>@endif</td>
                <td class="small">
                    <div>{{ $l->description }}</div>
                    @if($l->changes)
                        <details class="mt-1">
                            <summary class="text-primary">{{ isset($l->changes['_new']) ? 'Details' : (isset($l->changes['_old']) ? 'What was deleted' : count($l->changes).' '.Str::plural('field', count($l->changes)).' changed') }}</summary>
                            <table class="table table-sm table-borderless mb-0 mt-1 change-table">
                                @if(isset($l->changes['_new']) || isset($l->changes['_old']))
                                    @foreach($l->changes['_new'] ?? $l->changes['_old'] as $k => $v)
                                        <tr><td class="text-muted" style="width:9rem">{{ $fieldName($k) }}</td><td>{{ $show($v) }}</td></tr>
                                    @endforeach
                                @else
                                    @foreach($l->changes as $k => [$old, $new])
                                        <tr><td class="text-muted" style="width:9rem">{{ $fieldName($k) }}</td><td><span class="text-danger text-decoration-line-through">{{ $show($old) }}</span> <i class="bi bi-arrow-right mx-1 text-muted"></i> <span class="text-success fw-semibold">{{ $show($new) }}</span></td></tr>
                                    @endforeach
                                @endif
                            </table>
                        </details>
                    @endif
                </td>
                <td class="small text-muted text-nowrap" title="{{ $l->user_agent }}">{{ $l->ip ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-center text-muted py-4">No activity matches the filters.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</div></div>
<div class="mt-3">{{ $logs->links() }}</div>
@endsection
