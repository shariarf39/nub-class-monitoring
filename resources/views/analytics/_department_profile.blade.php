@use(App\Support\Days)
@use(App\Support\Heat)
{{-- Per-department slot profile: highest / lowest frequency slot, days, time of day, focus drill-down --}}
@php
    $active = $departments->filter(fn ($r) => $r['classes'] > 0)->sortBy(fn ($r) => $r['department']->code)->values();
    $cancelBy = collect($cancellations['departments'])->keyBy(fn ($r) => $r['department']->id);
    $focusRow = $active->first(fn ($r) => $r['department']->id === (int) request('focus')) ?? $departments->firstWhere('rank', 1) ?? $active->first();
@endphp

<div class="card mb-3" id="profile">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-bar-chart-steps me-1 text-primary"></i> Academic Program slot frequency — highest and lowest</span>
        <span class="small text-muted fw-normal">Day departments: Sat–Thu day slots · Evening departments: all slots and days</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>Academic Program</th>
                <th><i class="bi bi-arrow-up-circle text-danger"></i> Highest slot</th>
                <th><i class="bi bi-arrow-down-circle text-primary"></i> Lowest slot</th>
                <th>Unused slots</th>
                <th>Busiest day</th>
                <th>Quietest day</th>
                <th style="min-width:170px">Morning · Afternoon · Evening</th>
                <th class="text-end">Lab</th>
                <th class="text-end">Avg length</th>
                <th class="text-end">Classes / day</th>
                <th class="text-end">Cancelled</th>
            </tr>
            </thead>
            <tbody>
            @foreach($active as $r)
                @php $d = $r['department']; $tod = $r['tod']; @endphp
                <tr>
                    <td class="text-nowrap"><a href="{{ request()->fullUrlWithQuery(['focus' => $d->id]) }}#focus" class="d-inline-flex align-items-center gap-2 text-body"><span class="dept-swatch" style="background:{{ $d->color }}"></span><span class="fw-semibold">{{ $d->code }}</span></a></td>
                    <td class="text-nowrap">
                        @if($r['peak'])
                            <span class="fw-semibold">{{ $r['peak']['label'] }}</span> <span class="text-muted small">{{ $r['peak']['range'] }}</span>
                            <div class="small"><b>{{ $r['peak']['n'] }}</b> classes · {{ $r['peak_share'] }}% of all</div>
                        @else — @endif
                    </td>
                    <td class="text-nowrap">
                        @if($r['low'])
                            <span class="fw-semibold">{{ $r['low']['label'] }}</span> <span class="text-muted small">{{ $r['low']['range'] }}</span>
                            <div class="small"><b>{{ $r['low']['n'] }}</b> {{ Str::plural('class', $r['low']['n']) }}</div>
                        @else <span class="text-muted">—</span> @endif
                    </td>
                    <td class="small">{{ $r['idle_slots'] ? implode(', ', $r['idle_slots']) : 'none' }}</td>
                    <td class="text-nowrap">{{ $r['peak_day'] ? Days::short($r['peak_day']['day']) : '—' }} <span class="small text-muted">{{ $r['peak_day']['n'] ?? '' }}</span></td>
                    <td class="text-nowrap">{{ $r['quiet_day'] ? Days::short($r['quiet_day']['day']) : '—' }} <span class="small text-muted">{{ $r['quiet_day']['n'] ?? '' }}</span></td>
                    <td>
                        <div class="stack-bar" title="Morning {{ $tod['morning'] }}% · Afternoon {{ $tod['afternoon'] }}% · Evening {{ $tod['evening'] }}%">
                            @if($tod['morning'])<span style="width:{{ $tod['morning'] }}%;background:#9dc8f7"></span>@endif
                            @if($tod['afternoon'])<span style="width:{{ $tod['afternoon'] }}%;background:#338ced"></span>@endif
                            @if($tod['evening'])<span style="width:{{ $tod['evening'] }}%;background:#0e3d7e"></span>@endif
                        </div>
                        <div class="small text-muted mt-1">{{ $tod['morning'] }}% · {{ $tod['afternoon'] }}% · {{ $tod['evening'] }}%</div>
                    </td>
                    <td class="text-end">{{ $r['lab_share'] }}%</td>
                    <td class="text-end text-nowrap">{{ $r['avg_minutes'] }} min</td>
                    <td class="text-end">{{ $r['per_day'] }}</td>
                    <td class="text-end">{{ $cancelBy[$d->id]['count'] ?? 0 }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="card-footer small text-muted">
        Morning = starts before 12:00 · Afternoon = 12:00–17:00 · Evening = 17:00 or later.
        <span class="legend-chip" style="background:#9dc8f7"></span> morning <span class="legend-chip" style="background:#338ced"></span> afternoon <span class="legend-chip" style="background:#0e3d7e"></span> evening.
        Click a program to open its detail below.
    </div>
</div>

@if($focusRow)
    @php
        $fd = $focusRow['department'];
        $fm = $focusRow['matrix'];
        $fmax = max(1, collect($fm)->flatten()->max() ?? 1);
        $fdays = $fd->shift === 'day' ? array_values(array_diff(Days::codes(), ['FRI'])) : Days::codes();
        $fslots = $fd->shift === 'day' ? $slots->where('shift', 'day') : $slots;
        $slotTot = $focusRow['by_slot'];
        $facMax = max(1, max($focusRow['faculty_load'] ?: [1]));
        $roomMax = max(1, max($focusRow['room_load'] ?: [1]));
    @endphp
    <div class="card mb-3 focus-card" id="focus" style="--dept: {{ $fd->color }}">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="d-flex align-items-center gap-2"><i class="bi bi-bullseye text-primary"></i> Academic Program detail: {!! $fd->badge() !!} <span class="fw-normal">{{ $fd->name }}</span></span>
            <div class="dept-picker d-print-none">
                @if($scope['department'] ?? null)
                    @foreach($allDepartments as $pd)
                        <a href="{{ request()->fullUrlWithQuery(['department_id' => $pd->id, 'focus' => null]) }}#focus" class="{{ $pd->id === $fd->id ? 'active' : '' }}">{{ $pd->code }}</a>
                    @endforeach
                @else
                    @foreach($active as $r)
                        <a href="{{ request()->fullUrlWithQuery(['focus' => $r['department']->id]) }}#focus" class="{{ $r['department']->id === $fd->id ? 'active' : '' }}">{{ $r['department']->code }}</a>
                    @endforeach
                @endif
            </div>
        </div>
        <div class="card-body">
            <div class="row g-3 mb-3">
                <div class="col-6 col-lg-3"><div class="mini-stat"><div class="label">Classes / week</div><div class="value">{{ $focusRow['classes'] }}</div><div class="hint">{{ $focusRow['sections'] }} sections · {{ $focusRow['courses'] }} courses</div></div></div>
                <div class="col-6 col-lg-3"><div class="mini-stat"><div class="label">Highest slot</div><div class="value">{{ $focusRow['peak']['label'] ?? '—' }}</div><div class="hint">{{ $focusRow['peak']['n'] ?? 0 }} classes · {{ $focusRow['peak']['range'] ?? '' }}</div></div></div>
                <div class="col-6 col-lg-3"><div class="mini-stat"><div class="label">Lowest slot</div><div class="value">{{ $focusRow['low']['label'] ?? '—' }}</div><div class="hint">{{ $focusRow['low']['n'] ?? 0 }} {{ Str::plural('class', $focusRow['low']['n'] ?? 0) }}{{ $focusRow['idle_slots'] ? ' · unused: '.implode(', ', $focusRow['idle_slots']) : '' }}</div></div></div>
                <div class="col-6 col-lg-3"><div class="mini-stat"><div class="label">Use of own rooms</div><div class="value">{{ $focusRow['alloc_util'] !== null ? $focusRow['alloc_util'].'%' : '—' }}</div><div class="hint">rank {{ $focusRow['rank'] ?? '—' }} · score {{ $focusRow['score'] ?? '—' }}</div></div></div>
            </div>

            <div class="row g-4">
                <div class="col-xl-8">
                    <div class="fw-semibold mb-2">Classes by day and slot</div>
                    <div class="table-responsive">
                        <table class="table heat mb-0">
                            <thead><tr><th></th>@foreach($fslots as $sl)<th>{{ $sl->label }}<br><small class="text-muted fw-normal">{{ $sl->range() }}</small></th>@endforeach<th>Total</th></tr></thead>
                            @foreach($fdays as $day)
                                <tr>
                                    <th class="text-start">{{ Days::name($day) }}</th>
                                    @foreach($fslots as $sl)
                                        @php $v = $fm[$day][$sl->id] ?? 0; @endphp
                                        <td class="cell" style="background:{{ Heat::bg($v, $fmax) }};color:{{ Heat::fg($v, $fmax) }}">{{ $v ?: '·' }}</td>
                                    @endforeach
                                    <td class="fw-bold">{{ $focusRow['by_day'][$day] ?? 0 }}</td>
                                </tr>
                            @endforeach
                            <tr class="border-top">
                                <th class="text-start">All week</th>
                                @foreach($fslots as $sl)
                                    @php $t = $slotTot[$sl->id] ?? 0; @endphp
                                    <td class="fw-bold {{ ($focusRow['peak']['id'] ?? null) === $sl->id ? 'text-danger' : (($focusRow['low']['id'] ?? null) === $sl->id ? 'text-primary' : '') }}">
                                        {{ $t }}@if(($focusRow['peak']['id'] ?? null) === $sl->id) <i class="bi bi-caret-up-fill"></i>@elseif(($focusRow['low']['id'] ?? null) === $sl->id) <i class="bi bi-caret-down-fill"></i>@endif
                                    </td>
                                @endforeach
                                <td></td>
                            </tr>
                        </table>
                    </div>
                    <div class="small text-muted mt-2"><i class="bi bi-caret-up-fill"></i> highest-frequency slot · <i class="bi bi-caret-down-fill"></i> lowest (used) slot · darker = more classes.</div>
                </div>
                <div class="col-xl-4">
                    @if(config('features.teacher_load'))
                    <div class="fw-semibold mb-2">Faculty with most classes</div>
                    @forelse($focusRow['faculty_load'] as $f => $n)
                        <div class="d-flex align-items-center gap-2 mb-1 small">
                            <span style="width:3.5rem" class="fw-semibold">{{ $f }}</span>
                            <div class="bar-track flex-grow-1"><div class="bar-fill" style="width:{{ round($n / $facMax * 100) }}%"></div></div>
                            <span style="width:1.8rem" class="text-end">{{ $n }}</span>
                        </div>
                    @empty <div class="small text-muted">No faculty initials in the routine.</div> @endforelse

                    @endif
                    <div class="fw-semibold mb-2 {{ config('features.teacher_load') ? 'mt-3' : '' }}">Most used rooms</div>
                    @foreach($focusRow['room_load'] as $room => $n)
                        <div class="d-flex align-items-center gap-2 mb-1 small">
                            <span style="width:5.5rem" class="fw-semibold">{{ $room }}</span>
                            <div class="bar-track flex-grow-1"><div class="bar-fill" style="width:{{ round($n / $roomMax * 100) }}%"></div></div>
                            <span style="width:1.8rem" class="text-end">{{ $n }}</span>
                        </div>
                    @endforeach
                    <div class="small text-muted mt-3">
                        {{ $focusRow['rooms_used'] }} rooms used · {{ $focusRow['allocated_rooms'] }} allocated ·
                        {{ $focusRow['outside_own'] }} classes outside own rooms · {{ $focusRow['lab_share'] }}% labs ·
                        {{ $focusRow['active_days'] }} teaching days
                    </div>
                    <a href="{{ route('reports.department', $fd) }}" class="btn btn-sm btn-light mt-2">Full program report <i class="bi bi-arrow-right"></i></a>
                </div>
            </div>
        </div>
    </div>
@endif

{{-- Cancellations --}}
<div class="card mb-3" id="cancellations">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-calendar-x me-1 text-danger"></i> Class cancellations this semester</span>
        @if(auth()->user()->canEditSchedules())<a href="{{ route('cancellations.index') }}" class="small fw-normal">All cancellations <i class="bi bi-arrow-right"></i></a>@endif
    </div>
    <div class="card-body">
        @if(! $cancellations['total'])
            <div class="text-muted"><i class="bi bi-calendar-check me-1"></i>No classes have been cancelled this semester. When ACAD or a program cancels a class, the frequency by program, reason and slot appears here.</div>
        @else
            @php $cSlotMax = max(1, max($cancellations['by_slot'] ?: [1])); $cDeptMax = max(1, collect($cancellations['departments'])->max('count')); @endphp
            <div class="row g-4">
                <div class="col-lg-3">
                    <div class="mini-stat mb-2"><div class="label">Cancelled classes</div><div class="value">{{ $cancellations['total'] }}</div><div class="hint">{{ $cancellations['hours_freed'] }} room-hours freed</div></div>
                    <div class="fw-semibold small mb-1 mt-3">By reason</div>
                    @foreach($cancellations['by_reason'] as $k => $n)
                        <div class="d-flex justify-content-between small border-bottom py-1"><span>{{ \App\Models\ClassCancellation::REASONS[$k] ?? $k }}</span><b>{{ $n }}</b></div>
                    @endforeach
                </div>
                <div class="col-lg-5">
                    <div class="fw-semibold small mb-2">By program <span class="text-muted fw-normal">(rate = cancelled ÷ classes scheduled over {{ $cancellations['weeks'] }} weeks)</span></div>
                    @foreach($cancellations['departments'] as $r)
                        <div class="d-flex align-items-center gap-2 mb-1 small">
                            <span class="dept-swatch" style="background:{{ $r['department']->color }}"></span>
                            <span style="width:4.5rem" class="fw-semibold">{{ $r['department']->code }}</span>
                            <div class="bar-track flex-grow-1"><div class="bar-fill" style="width:{{ round($r['count'] / $cDeptMax * 100) }}%;background:#e11d48"></div></div>
                            <span style="width:2rem" class="text-end fw-bold">{{ $r['count'] }}</span>
                            <span style="width:3.5rem" class="text-end text-muted">{{ $r['rate'] !== null ? $r['rate'].'%' : '' }}</span>
                        </div>
                    @endforeach
                </div>
                <div class="col-lg-4">
                    <div class="fw-semibold small mb-2">By slot</div>
                    @foreach($slots as $sl)
                        @php $n = $cancellations['by_slot'][$sl->id] ?? 0; @endphp
                        <div class="d-flex align-items-center gap-2 mb-1 small">
                            <span style="width:5.5rem">{{ $sl->label }}</span>
                            <div class="bar-track flex-grow-1"><div class="bar-fill" style="width:{{ round($n / $cSlotMax * 100) }}%;background:#e11d48"></div></div>
                            <span style="width:1.8rem" class="text-end">{{ $n }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</div>
