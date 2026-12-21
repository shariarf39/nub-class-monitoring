{{--
    Idle / unused room capacity.
    Params: $cap (AnalyticsService::build result), optional $showTable (bool, per-department table when not scoped)
--}}
@php
    $capDept = $cap['scope']['department'];
    $capRow = $capDept ? $cap['departments']->first() : null;
    $byWindow = $capRow && $capRow['window_cells'] > 0;
    if ($byWindow) {
        $capTotal = $capRow['window_cells'];
        $capOwn = $capRow['own_used'];
        $capOther = $capRow['other_used'];
        $capIdle = max(0, $capTotal - $capOwn - $capOther);
    } else {
        $capTotal = $cap['summary']['total_cells'];
        $capOwn = $cap['summary']['occupied_cells'];
        $capOther = 0;
        $capIdle = $cap['summary']['free_cells'];
    }
    $capPct = fn ($v) => $capTotal ? round($v / $capTotal * 100, 1) : 0;
    $capSlots = $cap['slots']->count();
    $capDaySlots = $cap['slots']->where('shift', 'day')->count();
    $capEveSlots = $cap['slots']->where('shift', 'evening')->count();
    $capRows = ($showTable ?? false) && ! $capDept
        ? $cap['departments']->filter(fn ($r) => $r['window_cells'] > 0)->sortByDesc('idle_allocated')->values()
        : collect();
    $fmt = fn ($v) => number_format(round($v));
    $capPeriod = $cap['period'] ?? null;
    $idlePctOf = fn ($r) => (int) round($r['idle_allocated'] / max(1, $r['window_cells']) * 100);
@endphp
<div class="card capacity-card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-hourglass-split me-1 text-primary"></i>
            Room capacity: used vs idle{{ $capDept ? ' · '.$capDept->code : ' · whole university' }}</span>
        <span class="small text-muted fw-normal">{{ $capPeriod ? $capPeriod['label'].' ('.$capPeriod['days'].' '.Str::plural('day', $capPeriod['days']).')' : 'typical week' }} · 1 room-slot = 1 room × 1 time slot × 1 day</span>
    </div>
    <div class="card-body">
        <div class="row g-3 align-items-stretch mb-3">
            <div class="col-6 col-lg-3"><div class="cap-tile">
                <div class="label">Total room-slots</div><div class="value">{{ number_format($capTotal) }}</div>
                <div class="hint">
                    @if($byWindow)
                        {{ $capRow['allocated_rooms'] }} allocated {{ Str::plural('room', $capRow['allocated_rooms']) }} × {{ $capDept->shift === 'evening' ? 'evening' : 'day' }}-shift hours{{ $capPeriod ? ' on '.$capPeriod['days'].' '.Str::plural('date', $capPeriod['days']) : '' }}
                    @else
                        {{ $cap['summary']['rooms'] }} rooms × {{ $capPeriod ? $capPeriod['days'].' '.Str::plural('date', $capPeriod['days']) : '7 days' }} × {{ $capSlots }} slots
                    @endif
                </div></div></div>
            <div class="col-6 col-lg-3"><div class="cap-tile used">
                <div class="label">Used{{ $byWindow ? ' by '.$capDept->code : '' }}</div><div class="value">{{ $fmt($capOwn) }}</div>
                <div class="hint">{{ $capPct($capOwn) }}% of capacity</div></div></div>
            @if($byWindow)
                <div class="col-6 col-lg-3"><div class="cap-tile other">
                    <div class="label">Used by other depts</div><div class="value">{{ $fmt($capOther) }}</div>
                    <div class="hint">{{ $capPct($capOther) }}% · in {{ $capDept->code }}'s rooms</div></div></div>
            @endif
            <div class="col-6 col-lg-3"><div class="cap-tile idle">
                <div class="label">Idle (unused)</div><div class="value">{{ $fmt($capIdle) }}</div>
                <div class="hint">{{ $capPct($capIdle) }}% of capacity is empty</div></div></div>
        </div>

        <div class="cap-bar" role="img" aria-label="Used {{ $capPct($capOwn) }} percent, used by others {{ $capPct($capOther) }} percent, idle {{ $capPct($capIdle) }} percent">
            <span class="seg used" style="width: {{ $capPct($capOwn) }}%" title="Used{{ $byWindow ? ' by '.$capDept->code : '' }}: {{ $fmt($capOwn) }} ({{ $capPct($capOwn) }}%)"></span>
            @if($capOther > 0)<span class="seg other" style="width: {{ $capPct($capOther) }}%" title="Used by other departments: {{ $fmt($capOther) }} ({{ $capPct($capOther) }}%)"></span>@endif
            <span class="seg idle" style="width: {{ $capPct($capIdle) }}%" title="Idle: {{ $fmt($capIdle) }} ({{ $capPct($capIdle) }}%)"></span>
        </div>
        <div class="legend-row mt-2">
            <span><i class="lg-sw cap-used"></i> Used{{ $byWindow ? ' by '.$capDept->code : ' (a class is running)' }}</span>
            @if($byWindow)<span><i class="lg-sw cap-other"></i> Used by another department</span>@endif
            <span><i class="lg-sw cap-idle"></i> Idle: room free, nobody using it</span>
        </div>
        <div class="small text-muted mt-2">
            @if($byWindow)
                {{ $capDept->code }}'s hours: {{ $capDept->shift === 'evening'
                    ? 'Sat–Thu evening slots ('.$capEveSlots.' a day) plus all of Friday ('.$capSlots.' slots)'
                    : 'Sat–Thu day slots ('.$capDaySlots.' a day)' }}.
                @if($cap['scope']['outside'])
                    {{ $cap['scope']['outside'] }} of its classes run in rooms not allocated to it, so they are not counted here.
                @endif
            @elseif($capDept)
                {{ $capDept->code }} has no rooms allocated this semester, so this counts the rooms it uses.
            @else
                @if($capPeriod)
                    Every room in the filter, every slot, on each date: that week's odd/even labs, minus cancelled classes, plus approved bookings and exams.
                @else
                    Every room in the filter, every day (Sat–Fri), every slot shown. Odd/even-week labs count as half a slot.
                @endif
            @endif
        </div>

        @if($byWindow && ! empty($capRow['idle_by_slot']))
            @php
                $wSlots = $cap['slots']->keyBy('id');
                $wPct = fn ($v) => (int) round($v[0] / max(1, $v[1]) * 100);
                $wMost = collect($capRow['idle_by_slot'])->map(fn ($v, $sid) => ['what' => ($wSlots[$sid]->label ?? $sid).' ('.($wSlots[$sid]?->range() ?? '').')', 'idle' => $v[0], 'pct' => $wPct($v)])
                    ->concat(collect($capRow['idle_by_day'])->map(fn ($v, $d) => ['what' => \App\Support\Days::name($d), 'idle' => $v[0], 'pct' => $wPct($v)]))
                    ->filter(fn ($x) => $x['pct'] >= 80)->sortByDesc('pct')->values();
            @endphp
            <div class="idle-where mt-3">
                <div class="fw-semibold small mb-2"><i class="bi bi-search me-1"></i>Where is the idle? <span class="text-muted fw-normal">share of {{ $capDept->code }}'s room-slots left empty</span></div>
                <div class="row g-3">
                    <div class="col-lg-6">
                        <div class="small text-muted mb-1">By time slot (all {{ $capDept->shift === 'evening' ? 'days' : 'Sat–Thu' }})</div>
                        @foreach($cap['slots'] as $s)
                            @continue(! isset($capRow['idle_by_slot'][$s->id]))
                            <div class="d-flex align-items-center gap-2 small mb-1">
                                <span style="width:11.5rem" class="text-nowrap"><b>{{ $s->label }}</b> <span class="text-muted">{{ $s->range() }}</span></span>
                                <div class="bar-track flex-grow-1"><div class="bar-fill idle-fill" style="width:{{ $wPct($capRow['idle_by_slot'][$s->id]) }}%"></div></div>
                                <span class="text-end" style="width:6.5rem">{{ number_format(round($capRow['idle_by_slot'][$s->id][0])) }}/{{ $capRow['idle_by_slot'][$s->id][1] }} · {{ $wPct($capRow['idle_by_slot'][$s->id]) }}%</span>
                            </div>
                        @endforeach
                    </div>
                    <div class="col-lg-6">
                        <div class="small text-muted mb-1">By day (all slots)</div>
                        @foreach($capRow['idle_by_day'] as $d => $v)
                            <div class="d-flex align-items-center gap-2 small mb-1">
                                <span style="width:6rem"><b>{{ \App\Support\Days::name($d) }}</b></span>
                                <div class="bar-track flex-grow-1"><div class="bar-fill idle-fill" style="width:{{ $wPct($v) }}%"></div></div>
                                <span class="text-end" style="width:6.5rem">{{ number_format(round($v[0])) }}/{{ $v[1] }} · {{ $wPct($v) }}%</span>
                            </div>
                        @endforeach
                    </div>
                </div>
                @if($wMost->isNotEmpty())
                    <div class="small mt-2 p-2 rounded bg-body-tertiary">
                        <i class="bi bi-lightbulb text-warning me-1"></i>
                        Mostly empty in {{ $capDept->code }}'s routine: {{ $wMost->map(fn ($x) => $x['what'].' '.$x['pct'].'%')->implode(', ') }}.
                        These are free hours in the published routine, not missing data.
                    </div>
                @endif
            </div>
        @endif

        @if($capRows->isNotEmpty())
            <div class="table-responsive mt-3">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr>
                        <th>Department</th><th class="text-end">Rooms</th><th class="text-end">Room-slots</th>
                        <th class="text-end">Used by dept</th><th class="text-end">Used by others</th><th class="text-end">Idle</th><th style="min-width:9rem">Idle share</th>
                    </tr></thead>
                    <tbody>
                    @foreach($capRows as $r)
                        <tr>
                            <td><span class="dept-swatch me-1" style="background:{{ $r['department']->color }}"></span><a href="{{ route('reports.department', $r['department']) }}" class="fw-semibold text-body">{{ $r['department']->code }}</a>
                                <span class="small text-muted">{{ $r['department']->shift === 'evening' ? 'evening' : 'day' }}</span></td>
                            <td class="text-end">{{ $r['allocated_rooms'] }}</td>
                            <td class="text-end">{{ number_format($r['window_cells']) }}</td>
                            <td class="text-end">{{ $fmt($r['own_used']) }}</td>
                            <td class="text-end">{{ $fmt($r['other_used']) }}</td>
                            <td class="text-end fw-semibold">{{ number_format($r['idle_allocated']) }}</td>
                            <td><div class="d-flex align-items-center gap-2"><div class="bar-track flex-grow-1"><div class="bar-fill idle-fill" style="width:{{ $idlePctOf($r) }}%"></div></div><span class="small" style="width:2.6rem">{{ $idlePctOf($r) }}%</span></div></td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr class="fw-semibold">
                        <td>All allocated rooms</td><td class="text-end">{{ $capRows->sum('allocated_rooms') }}</td>
                        <td class="text-end">{{ number_format($capRows->sum('window_cells')) }}</td>
                        <td class="text-end">{{ $fmt($capRows->sum('own_used')) }}</td><td class="text-end">{{ $fmt($capRows->sum('other_used')) }}</td>
                        <td class="text-end">{{ number_format($capRows->sum('idle_allocated')) }}</td>
                        <td>{{ round($capRows->sum('idle_allocated') / max(1, $capRows->sum('window_cells')) * 100) }}% idle</td>
                    </tr></tfoot>
                </table>
            </div>
            <div class="small text-muted mt-1">Room-slots for each department = its allocated rooms × its own shift hours. A room shared by a day and an evening department is counted once for each shift.</div>
        @endif
    </div>
</div>
