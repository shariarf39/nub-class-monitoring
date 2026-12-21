{{--
    Shared filter bar: department, period (typical week / one date / date range), building, room type, shift.
    Params: $f (DashFilters::from), $action (form URL), $deptOptions (Collection|null; null = department fixed),
            $allOption (bool: offer "All departments"), $semester
--}}
@php
    $dfQuick = \App\Support\DashFilters::quickRanges($semester ?? null);
    $dfFrom = $f['from']?->toDateString();
    $dfTo = $f['to']?->toDateString();
    $dfKeep = fn (array $extra) => $action.'?'.http_build_query(array_filter(array_merge(request()->except(['from', 'to', 'page']), $extra), fn ($v) => $v !== null && $v !== ''));
    $dfActive = collect([$f['department_id'] && ($allOption ?? true), $f['dated'], $f['building'], $f['type'], $f['shift']])->filter()->count();
@endphp
<form method="GET" action="{{ $action }}" class="card filter-bar mb-3 d-print-none">
    <div class="card-body py-2">
        <div class="row g-2 align-items-end">
            @if($deptOptions)
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label small mb-0">Department</label>
                    <select name="department_id" class="form-select form-select-sm">
                        @if($allOption ?? true)<option value="">All departments (whole university)</option>@endif
                        @foreach($deptOptions as $d)
                            <option value="{{ $d->id }}" @selected($f['department_id'] === $d->id)>{{ $d->code }} — {{ $d->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="col-6 col-sm-3 col-lg-2">
                <label class="form-label small mb-0">From date</label>
                <input type="date" name="from" value="{{ $dfFrom }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-sm-3 col-lg-2">
                <label class="form-label small mb-0">To date</label>
                <input type="date" name="to" value="{{ $dfTo }}" class="form-control form-control-sm">
            </div>
            <div class="col-4 col-lg-auto">
                <label class="form-label small mb-0">Building</label>
                <select name="building" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach(\App\Support\RoomCode::BUILDINGS as $k => $v)<option value="{{ $k }}" @selected($f['building'] === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-4 col-lg-auto">
                <label class="form-label small mb-0">Room type</label>
                <select name="type" class="form-select form-select-sm">
                    <option value="">Classrooms &amp; labs</option>
                    <option value="classroom" @selected($f['type'] === 'classroom')>Classrooms</option>
                    <option value="lab" @selected($f['type'] === 'lab')>Labs</option>
                </select>
            </div>
            <div class="col-4 col-lg-auto">
                <label class="form-label small mb-0">Shift</label>
                <select name="shift" class="form-select form-select-sm">
                    <option value="">Day &amp; evening</option>
                    @foreach(\App\Support\DashFilters::SHIFTS as $k => $v)<option value="{{ $k }}" @selected($f['shift'] === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="col-auto d-flex gap-1">
                <button class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1"></i>Apply</button>
                @if($dfActive)<a href="{{ $action }}" class="btn btn-light btn-sm" title="Clear all filters"><i class="bi bi-x-lg"></i> Clear</a>@endif
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-1 mt-2 small">
            <span class="text-muted me-1">Period:</span>
            <a href="{{ $dfKeep([]) }}" class="period-pill {{ $f['dated'] ? '' : 'active' }}">Typical week (routine)</a>
            @foreach($dfQuick as $label => [$qf, $qt])
                <a href="{{ $dfKeep(['from' => $qf, 'to' => $qt]) }}" class="period-pill {{ $dfFrom === $qf && $dfTo === $qt ? 'active' : '' }}">{{ $label }}</a>
            @endforeach
            <span class="text-muted ms-2">
                @if($f['dated'])
                    Showing real dates: {{ $f['from']->format('d M Y') }}{{ $dfFrom !== $dfTo ? ' – '.$f['to']->format('d M Y') : '' }}
                    (that week's odd/even labs, minus cancelled classes, plus bookings and exams).
                @else
                    Showing the weekly routine pattern. Pick dates to see a real day, week or month.
                @endif
            </span>
        </div>
    </div>
</form>
