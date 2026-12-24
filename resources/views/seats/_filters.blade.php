{{-- Filters shared by the room fit and detailed analysis pages. Needs $f, $departments, $slots, $roomList, $route. --}}
@php
    use App\Services\SeatCheckService;
    use App\Support\Days;
    $active = collect($f)->except('departments')->filter(fn ($v) => $v !== null && $v !== '')->count();
@endphp
<form method="GET" action="{{ route($route) }}" class="card filter-bar mb-3 d-print-none"><div class="card-body">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-4 col-xl-3"><label class="form-label small mb-0">Search</label>
            <input type="search" name="q" value="{{ $f['q'] ?? '' }}" class="form-control form-control-sm" placeholder="Course, section, teacher, room…"></div>
        <div class="col-6 col-md-4 col-xl-2"><label class="form-label small mb-0">Department</label>
            <select name="department_id" class="form-select form-select-sm">
                @if($departments->count() > 1)<option value="">All departments</option>@endif
                @foreach($departments as $d)<option value="{{ $d->id }}" @selected(($f['department_id'] ?? null) == $d->id)>{{ $d->code }}</option>@endforeach
            </select></div>
        <div class="col-6 col-md-4 col-xl-2"><label class="form-label small mb-0">Programme</label>
            <select name="shift" class="form-select form-select-sm"><option value="">Day & evening</option>
                <option value="day" @selected(($f['shift'] ?? null) === 'day')>Day programmes</option>
                <option value="evening" @selected(($f['shift'] ?? null) === 'evening')>Evening programmes</option>
            </select></div>
        <div class="col-6 col-md-3 col-xl-2"><label class="form-label small mb-0">Day</label>
            <select name="day" class="form-select form-select-sm"><option value="">All days</option>
                @foreach(Days::codes() as $d)<option value="{{ $d }}" @selected(($f['day'] ?? null) === $d)>{{ Days::name($d) }}</option>@endforeach
            </select></div>
        <div class="col-6 col-md-3 col-xl-3"><label class="form-label small mb-0">Time slot</label>
            <select name="slot" class="form-select form-select-sm"><option value="">All times</option>
                @foreach($slots as $sl)<option value="{{ $sl->id }}" @selected(($f['slot'] ?? null) == $sl->id)>{{ $sl->label }} · {{ $sl->range() }}</option>@endforeach
            </select></div>
        <div class="col-6 col-md-3 col-xl-2"><label class="form-label small mb-0">Building</label>
            <select name="building" class="form-select form-select-sm"><option value="">All buildings</option>
                @foreach(['MB' => 'Main (MB)', 'TB' => 'Textile (TB)', 'BASEMENT' => 'Basement'] as $k => $v)<option value="{{ $k }}" @selected(($f['building'] ?? null) === $k)>{{ $v }}</option>@endforeach
            </select></div>
        <div class="col-6 col-md-3 col-xl-2"><label class="form-label small mb-0">Room type</label>
            <select name="type" class="form-select form-select-sm"><option value="">Classrooms & labs</option>
                <option value="classroom" @selected(($f['type'] ?? null) === 'classroom')>Classrooms</option>
                <option value="lab" @selected(($f['type'] ?? null) === 'lab')>Labs</option>
            </select></div>
        <div class="col-6 col-md-4 col-xl-2"><label class="form-label small mb-0">Room</label>
            <select name="room_id" class="form-select form-select-sm"><option value="">All rooms</option>
                @foreach($roomList->groupBy('building') as $b => $rs)
                    <optgroup label="{{ $b }}">
                        @foreach($rs as $r)<option value="{{ $r->id }}" @selected(($f['room_id'] ?? null) == $r->id)>{{ $r->label() }}{{ $r->capacity ? ' · '.$r->capacity.' seats' : '' }}{{ $r->type === 'lab' ? ' · lab' : '' }}</option>@endforeach
                    </optgroup>
                @endforeach
            </select></div>
        <div class="col-6 col-md-4 col-xl-2"><label class="form-label small mb-0">Status</label>
            <select name="status" class="form-select form-select-sm"><option value="">Any status</option>
                @foreach(SeatCheckService::STATUSES as $k => $v)<option value="{{ $k }}" @selected(($f['status'] ?? null) === $k)>{{ $v[0] }}</option>@endforeach
                <option value="under" @selected(($f['status'] ?? null) === 'under')>Underused (fits, under {{ SeatCheckService::UNDER }}% filled)</option>
            </select></div>
        <div class="col-md-auto d-flex gap-1">
            <button class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1"></i>Apply</button>
            <a href="{{ route($route) }}" class="btn btn-light btn-sm" title="Clear all filters"><i class="bi bi-x-lg"></i>@if($active) <span class="small">{{ $active }}</span>@endif</a>
        </div>
    </div>
</div></form>
