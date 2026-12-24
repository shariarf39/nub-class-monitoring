@extends('layouts.app')
@section('title', 'Analytics')
@section('content')
@use(App\Support\Days)
@use(App\Support\Heat)
@php
    $s = $summary;
    $deptSlotMax = max(1, collect($departmentSlot)->flatMap(fn ($r) => $r['data'])->max() ?? 1);
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-end mb-3">
    <div>
        <h3 class="page-title"><i class="bi bi-graph-up-arrow text-primary"></i> Class &amp; Room Analytics — {{ $semester->name }}</h3>
        <div class="page-sub">How the university's rooms are used across the week: busy and quiet times, buildings, programs and data problems.</div>
    </div>
    <div class="d-flex gap-2 d-print-none">
        <div class="dropdown">
            <button class="btn btn-outline-primary btn-sm dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-download"></i> Export CSV</button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="{{ route('analytics.export', ['type' => 'departments'] + request()->only(['department_id', 'building', 'type', 'shift'])) }}">Academic Program ranking</a></li>
                <li><a class="dropdown-item" href="{{ route('analytics.export', ['type' => 'rooms'] + request()->only(['department_id', 'building', 'type', 'shift'])) }}">Room utilisation</a></li>
                <li><a class="dropdown-item" href="{{ route('analytics.export', ['type' => 'slots'] + request()->only(['department_id', 'building', 'type', 'shift'])) }}">Day × slot heatmap</a></li>
            </ul>
        </div>
        <button onclick="window.print()" class="btn btn-outline-secondary btn-sm"><i class="bi bi-printer"></i> Print</button>
    </div>
</div>

@include('partials.dash-filters', ['action' => route('analytics'), 'deptOptions' => $allDepartments, 'allOption' => ! $ownOnly])
<div class="small text-muted mb-3">A <b>room-slot</b> = one room in one standard time slot on one day @php
    $ixParts = collect($summary['shifts'] ?? [])->filter(fn ($x) => $x['total'] > 0)
        ->map(fn ($x, $k) => $x['rooms'].' rooms × '.($k === 'day' ? '6 days (Sat–Thu)' : 'Friday').' × '.$x['slots_per_day'].' slots'.($k === 'evening' ? ' (until '.\App\Support\Hours::eveningUntilLabel().')' : '').($x['extra'] ? ' + '.$x['extra'].' after '.\App\Support\Hours::eveningUntilLabel().': only the room-slots where a class is held' : ''));
@endphp
({{ $ixParts->isNotEmpty() ? $ixParts->implode(' + ') : $summary['rooms'].' '.($scope['department'] ? $scope['department']->code.' ' : '').'rooms in its hours' }} = {{ number_format($summary['total_cells']) }} a typical week).</div>

@if($scope['department'])
    <div class="scope-banner mb-3" style="--dept: {{ $scope['department']->color }}">
        <span class="dept-swatch" style="background:{{ $scope['department']->color }}"></span>
        <div class="flex-grow-1">
            <b>{{ $scope['department']->name }}</b> only. All figures on this page are for {{ $scope['department']->code }}.
            Percentages are out of its <b>{{ $scope['rooms'] }} {{ $scope['basis'] === 'allocated' ? 'allocated' : 'used' }} {{ Str::plural('room', $scope['rooms']) }}</b>
            ({{ $summary['classrooms'] }} classrooms · {{ $summary['labs'] }} labs){{ $scope['basis'] === 'used' ? ', because it has no room allocation this semester' : '' }}.
        </div>
        @unless($ownOnly)<a href="{{ request()->fullUrlWithQuery(['department_id' => null, 'focus' => null]) }}" class="btn btn-sm btn-light text-nowrap"><i class="bi bi-x-lg me-1"></i>Whole university</a>@endunless
    </div>
@endif

{{-- KPI row --}}
<div class="row g-3 mb-3">
    <div class="col-6 col-md-4 col-xxl-2"><div class="kpi accent"><div class="label">{{ $scope['department'] ? 'Use of its rooms' : 'Overall utilisation' }}</div><div class="value">{{ $s['utilization'] }}%</div><div class="hint">{{ number_format($s['occupied_cells']) }} of {{ number_format($s['total_cells']) }} room-slots</div></div></div>
    <div class="col-6 col-md-4 col-xxl-2"><div class="kpi"><div class="label">Classes / week</div><div class="value">{{ number_format($s['classes']) }}</div><div class="hint">{{ $s['sections'] }} sections · {{ $s['contact_hours'] }} h</div></div></div>
    <div class="col-6 col-md-4 col-xxl-2"><div class="kpi"><div class="label">{{ $scope['department'] ? ($scope['basis'] === 'allocated' ? 'Allocated rooms' : 'Rooms used') : 'Rooms' }}</div>
        <div class="kpi-split">
            @if($s['classrooms'] || ! $s['labs'])<div><div class="value">{{ $s['classrooms'] }}</div><div class="hint">Classrooms</div></div>@endif
            @if($s['labs'])<div class="lab"><div class="value">{{ $s['labs'] }}</div><div class="hint">Labs</div></div>@endif
        </div></div></div>
    <div class="col-6 col-md-4 col-xxl-2"><div class="kpi"><div class="label">Peak time</div><div class="value" style="font-size:1.15rem">{{ $s['peak'] ? Days::short($s['peak']['day']).' · '.$s['peak']['slot'] : '—' }}</div><div class="hint">{{ $s['peak']['slot_range'] ?? '' }} · {{ $s['peak']['pct'] ?? 0 }}% busy</div></div></div>
    <div class="col-6 col-md-4 col-xxl-2"><div class="kpi"><div class="label">Quietest time (Sat–Thu)</div><div class="value" style="font-size:1.15rem">{{ $s['low'] ? Days::short($s['low']['day']).' · '.$s['low']['slot'] : '—' }}</div><div class="hint">{{ $s['low']['free'] ?? 0 }} rooms free · {{ $s['low']['pct'] ?? 0 }}% busy</div></div></div>
    <div class="col-6 col-md-4 col-xxl-2"><div class="kpi"><div class="label">Data problems</div><div class="value {{ $s['room_clashes'] ? 'text-danger' : 'text-success' }}">{{ $s['room_clashes'] }}</div><div class="hint">room clashes · {{ $s['faculty_clashes'] }} faculty clashes</div></div></div>
</div>

<div class="mb-3" id="capacity">
    @include('analytics._capacity', ['cap' => $capView ?? $cap, 'showTable' => true])
</div>
@if($dated)
    <div class="mb-3">@include('analytics._heatmap', ['heatmap' => $capView['heatmap'], 'slots' => $capView['slots'], 'days' => $capView['days'], 'scope' => $capView['scope'], 'rowLabels' => $capView['rowLabels']])</div>
    <div class="mb-3">@include('analytics._dates')</div>
    <div class="alert alert-light border small mb-3"><i class="bi bi-info-circle me-1"></i>The sections below describe the <b>typical week</b> of the routine (with the same program, building, room-type and shift filters).</div>
@endif

<div class="row g-3 mb-3">
    {{-- Day × slot heatmap --}}
    <div class="col-12">
        @include('analytics._heatmap')
    </div>

    {{-- slot frequency --}}
    <div class="col-12">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-bar-chart"></i> Frequency by time slot</div>
            <div class="card-body">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Slot</th><th class="text-end">Classes</th><th style="width:38%">Busy</th><th>Level</th></tr></thead>
                    @foreach($slotTotals as $t)
                        <tr>
                            <td><b>{{ $t['label'] }}</b><br><small class="text-muted">{{ $t['range'] }}</small></td>
                            <td class="text-end">{{ $t['classes'] }}</td>
                            <td><div class="progress"><div class="progress-bar" style="width:{{ $t['pct'] }}%;background:#257de0"></div></div><small>{{ $t['pct'] }}%</small></td>
                            <td>{!! Heat::levelBadge($t['level']) !!}</td>
                        </tr>
                    @endforeach
                </table>
                <div class="small text-muted mt-2">
                    <b>Busiest slot:</b> {{ $s['busiest_slot']['label'] ?? '—' }} ({{ $s['busiest_slot']['range'] ?? '' }}) ·
                    <b>Quietest:</b> {{ $s['quietest_slot']['label'] ?? '—' }} ({{ $s['quietest_slot']['range'] ?? '' }})
                </div>
                @include('partials.legend', ['title' => 'Level', 'class' => 'mt-2', 'items' => [
                    [['html' => Heat::levelBadge('High')], '80%+ busy: high density'], [['html' => Heat::levelBadge('Medium')], '45–79%: moderate'],
                    [['html' => Heat::levelBadge('Low')], 'under 45%'], [['html' => Heat::levelBadge('Idle')], 'not used'],
                    [['style' => 'background:#257de0'], 'bar = % of room-slots in use'],
                ]])
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-clock-history"></i> Classes running each hour (whole week)</div>
            <div class="card-body"><canvas id="hourlyChart" height="200" aria-label="Classes running per hour"></canvas>
                <div class="small text-muted mt-1">Odd/even-week labs count as half. Use this to spot the morning rush and the empty late afternoon.</div></div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-calendar-week"></i> Utilisation by day</div>
            <div class="card-body"><canvas id="dayChart" height="200" aria-label="Utilisation by day"></canvas>
                <div class="small text-muted mt-1"><b>Busiest day:</b> {{ $s['busiest_day']['name'] ?? '—' }} ({{ $s['busiest_day']['pct'] ?? 0 }}%) · <b>Quietest:</b> {{ $s['quietest_day']['name'] ?? '—' }} ({{ $s['quietest_day']['pct'] ?? 0 }}%)</div></div>
        </div>
    </div>
</div>

{{-- Academic Program ranking --}}
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-trophy"></i> Academic Program performance — how well each program uses its rooms</span>
        <a class="small" data-bs-toggle="collapse" href="#scoreHelp">How is the score calculated?</a>
    </div>
    <div class="collapse" id="scoreHelp">
        <div class="alert alert-light border m-3 mb-0 small">
            <b>Score (0–100)</b> = 60% × <i>use of own rooms</i> + 25% × <i>classes held in own rooms</i> + 15% × <i>clash-free share</i>.<br>
            <b>Use of own rooms</b>: of all slots in the program's shift window (Day = Sat–Thu day slots; Evening = Friday until {{ \App\Support\Hours::eveningUntilLabel() }}, plus Friday classes after it) in the rooms allocated to it, the share in which it actually holds a class.
            <b>Idle allocated slots</b> are slots in those rooms nobody used — capacity that can be lent to other programs through bookings.
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>#</th><th>Academic Program</th><th class="text-end">Classes</th><th class="text-end">Sections</th><th class="text-end">Faculty</th><th class="text-end">Hours</th>
                        <th class="text-end">Allocated</th><th class="text-end">Used</th><th style="width:14%">Use of own rooms</th><th class="text-end">In own rooms</th><th class="text-end">Idle slots</th><th class="text-end">Clashes</th><th>Peak slot</th><th style="width:12%">Score</th></tr>
                </thead>
                <tbody>
                @foreach($departments as $r)
                    @php($d = $r['department'])
                    <tr class="{{ $r['rank'] === 1 ? 'rank-1' : '' }}">
                        <td>{{ $r['rank'] ?? '—' }}</td>
                        <td class="text-nowrap"><a href="{{ route('reports.department', $d) }}" class="d-inline-flex align-items-center gap-2 text-body"><span class="dept-swatch" style="background:{{ $d->color }}"></span><span class="lh-sm"><span class="fw-semibold d-block">{{ $d->code }}</span><small class="text-muted d-inline-block text-truncate" style="max-width:150px">{{ $d->name }}</small></span></a></td>
                        <td class="text-end">{{ $r['classes'] }}</td>
                        <td class="text-end">{{ $r['sections'] }}</td>
                        <td class="text-end">{{ $r['faculty'] }}</td>
                        <td class="text-end">{{ $r['hours'] }}</td>
                        <td class="text-end">{{ $r['allocated_rooms'] }}</td>
                        <td class="text-end">{{ $r['rooms_used'] }}</td>
                        <td>@if($r['alloc_util'] !== null)<div class="progress"><div class="progress-bar" style="width:{{ $r['alloc_util'] }}%;background:#257de0"></div></div><small>{{ $r['alloc_util'] }}%</small>@else<small class="text-muted">no allocation</small>@endif</td>
                        <td class="text-end">{{ $r['in_own_rooms'] !== null ? $r['in_own_rooms'].'%' : '—' }}</td>
                        <td class="text-end">{{ number_format($r['idle_allocated']) }}</td>
                        <td class="text-end {{ $r['clashes'] ? 'text-danger fw-bold' : '' }}">{{ $r['clashes'] }}</td>
                        <td><small>{{ $r['peak_slot'] ?? '—' }}</small></td>
                        <td>@if($r['score'] !== null)<div class="progress"><div class="progress-bar" style="width:{{ $r['score'] }}%;background:#1757ac"></div></div><small class="fw-bold">{{ $r['score'] }}</small>@else<small class="text-muted">no routine</small>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    {{-- Academic Program × slot --}}
    <div class="col-12">
        <div class="card h-100">
            <div class="card-header d-flex flex-wrap justify-content-between gap-2"><span><i class="bi bi-people"></i> When does each program teach? (classes per slot, whole week)</span><span class="small fw-normal text-muted"><i class="bi bi-caret-up-fill"></i> program's highest slot · <i class="bi bi-caret-down-fill"></i> lowest used slot</span></div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table heat mb-0">
                        <thead><tr><th></th>@foreach($slots as $sl)<th>{{ $sl->label }}</th>@endforeach<th title="A class spanning two slots counts in both">Slot-uses</th></tr></thead>
                        @forelse($departmentSlot as $row)
                            <tr>
                                <th class="text-start"><span class="badge" style="background:{{ $row['color'] }};color:{{ \App\Models\Department::contrastFor($row['color']) }}">{{ $row['code'] }}</span></th>
                                @php($hi = max($row['data']))
                                @php($nz = array_filter($row['data']))
                                @php($lo = count($nz) > 1 ? min($nz) : null)
                                @foreach($row['data'] as $v)
                                    <td class="cell" style="background:{{ Heat::bg($v, $deptSlotMax) }};color:{{ Heat::fg($v, $deptSlotMax) }}">{{ $v ?: '·' }}@if($v && $v === $hi)<span class="mark"><i class="bi bi-caret-up-fill"></i></span>@elseif($v && $v === $lo)<span class="mark"><i class="bi bi-caret-down-fill"></i></span>@endif</td>
                                @endforeach
                                <td class="fw-bold">{{ array_sum($row['data']) }}</td>
                            </tr>
                        @empty
                            <tr><td class="text-muted">No routines uploaded yet.</td></tr>
                        @endforelse
                    </table>
                </div>
                @include('partials.legend', ['class' => 'mt-2', 'items' => [
                    [['style' => 'background:'.Heat::bg(0)], '· = no class'],
                    [['style' => 'background:'.Heat::bg($deptSlotMax * .3, $deptSlotMax)], 'few classes'],
                    [['style' => 'background:'.Heat::bg($deptSlotMax, $deptSlotMax)], $deptSlotMax.' classes (most)'],
                    [['html' => '<i class="bi bi-caret-up-fill"></i>'], "program's highest slot"],
                    [['html' => '<i class="bi bi-caret-down-fill"></i>'], 'lowest slot it uses'],
                    [['html' => '<span class="badge bg-secondary">CODE</span>'], 'badge colour = program colour'],
                ]])
            </div>
        </div>
    </div>
    {{-- Buildings --}}
    <div class="col-12">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-buildings"></i> Buildings</div>
            <div class="card-body">
                <table class="table table-sm align-middle">
                    <thead><tr><th>Building</th><th class="text-end">Rooms</th><th class="text-end">Seats</th><th class="text-end">Classes</th><th style="width:30%">Utilisation</th><th>Level</th></tr></thead>
                    @foreach($buildings as $b)
                        <tr>
                            <td><b>{{ $b['code'] }}</b><br><small class="text-muted">{{ $b['label'] }}</small></td>
                            <td class="text-end">{{ $b['rooms'] }}<br><small class="text-muted">{{ $b['labs'] }} labs</small></td>
                            <td class="text-end">{{ number_format($b['seats']) }}</td>
                            <td class="text-end">{{ $b['classes'] }}</td>
                            <td><div class="progress"><div class="progress-bar" style="width:{{ $b['pct'] }}%;background:#257de0"></div></div><small>{{ $b['pct'] }}% · {{ number_format($b['free']) }} free slots</small></td>
                            <td>{!! Heat::levelBadge($b['level']) !!}</td>
                        </tr>
                    @endforeach
                </table>
                <h6 class="small text-muted mt-3">Building × slot (% busy)</h6>
                <table class="table heat mb-0">
                    <thead><tr><th></th>@foreach($slots as $sl)<th class="small">{{ str_replace(['Slot ','Evening '],['S','E'],$sl->label) }}</th>@endforeach</tr></thead>
                    @foreach($buildingSlot as $code => $vals)
                        <tr><th class="text-start">{{ $code }}</th>
                            @foreach($slots as $sl)<td class="cell" style="background:{{ Heat::bg($vals[$sl->id]) }};color:{{ Heat::fg($vals[$sl->id]) }}">{{ round($vals[$sl->id]) }}</td>@endforeach
                        </tr>
                    @endforeach
                </table>
                @include('partials.legend', ['title' => 'Level', 'class' => 'mt-2', 'items' => [
                    [['html' => Heat::levelBadge('High')], '80%+ busy: high density'], [['html' => Heat::levelBadge('Medium')], '45–79%: moderate'],
                    [['html' => Heat::levelBadge('Low')], 'under 45%'], [['html' => Heat::levelBadge('Idle')], 'not used'],
                    [['style' => 'background:#257de0'], 'bar = % of room-slots in use'],
                    [['style' => 'background:linear-gradient(90deg,#f3f8fe,#338ced,#0e3d7e)'], 'building × slot: 0% light → 100% dark'],
                ]])
            </div>
        </div>
    </div>
</div>

@include('analytics._department_profile')

<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-fire"></i> Most used rooms</div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0 align-middle">
                    <thead class="table-light"><tr><th>Room</th><th>Type</th><th class="text-end">Classes</th><th class="text-end">Hours</th><th style="width:35%">Utilisation</th></tr></thead>
                    @foreach($rooms->take(12) as $r)
                        <tr><td><a href="{{ route('rooms.show', $r['room']) }}">{{ $r['room']->label() }}</a></td><td><small>{{ $r['room']->type }}</small></td><td class="text-end">{{ $r['classes'] }}</td><td class="text-end">{{ $r['hours'] }}</td>
                            <td><div class="progress"><div class="progress-bar" style="width:{{ $r['pct'] }}%;background:#1757ac"></div></div><small>{{ $r['pct'] }}%</small></td></tr>
                    @endforeach
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-snow"></i> Least used rooms <small class="text-muted fw-normal">— {{ $s['never_used_rooms'] }} rooms have no class at all</small></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0 align-middle">
                    <thead class="table-light"><tr><th>Room</th><th>Type</th><th class="text-end">Seats</th><th class="text-end">Classes</th><th style="width:35%">Utilisation</th></tr></thead>
                    @foreach($rooms->sortBy('pct')->take(12) as $r)
                        <tr><td><a href="{{ route('rooms.show', $r['room']) }}">{{ $r['room']->label() }}</a></td><td><small>{{ $r['room']->type }}</small></td><td class="text-end">{{ $r['room']->capacity }}</td><td class="text-end">{{ $r['classes'] }}</td>
                            <td><div class="progress"><div class="progress-bar" style="width:{{ $r['pct'] }}%;background:#84b9f3"></div></div><small>{{ $r['pct'] }}%</small></td></tr>
                    @endforeach
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-exclamation-triangle text-danger"></i> Room clashes — two classes in one room at the same time ({{ count($clashes['room']) }})</div>
            <div class="card-body p-0" style="max-height:360px;overflow:auto">
                <table class="table table-sm mb-0">
                    <thead class="table-light"><tr><th>Day</th><th>Room</th><th>Class A</th><th>Class B</th></tr></thead>
                    @forelse(collect($clashes['room'])->take(100) as $c)
                        <tr><td>{{ Days::short($c['day']) }}</td><td>{{ $c['room']?->label() }}</td>
                            <td>{{ $c['a']->department->code }} {{ $c['a']->title() }} <small class="text-muted">{{ $c['a']->timeRange() }}</small></td>
                            <td>{{ $c['b']->department->code }} {{ $c['b']->title() }} <small class="text-muted">{{ $c['b']->timeRange() }}</small></td></tr>
                    @empty
                        <tr><td colspan="4" class="text-success"><i class="bi bi-check-circle"></i> No clashes.</td></tr>
                    @endforelse
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-bookmark-check"></i> Room bookings this semester</div>
            <div class="card-body">
                <div class="row text-center mb-2">
                    <div class="col"><div class="fs-4 fw-bold">{{ $bookings['total'] }}</div><small class="text-muted">requests</small></div>
                    <div class="col"><div class="fs-4 fw-bold text-success">{{ $bookings['by_status']['approved'] ?? 0 }}</div><small class="text-muted">approved</small></div>
                    <div class="col"><div class="fs-4 fw-bold text-warning">{{ ($bookings['by_status']['pending_acad'] ?? 0) + ($bookings['by_status']['pending_department'] ?? 0) }}</div><small class="text-muted">pending</small></div>
                    <div class="col"><div class="fs-4 fw-bold">{{ $bookings['approved_hours'] }}</div><small class="text-muted">hours booked</small></div>
                </div>
                <table class="table table-sm mb-0">
                    @forelse($bookings['by_purpose'] as $p => $n)
                        <tr><td>{{ \App\Models\Booking::PURPOSES[$p] ?? $p }}</td><td class="text-end">{{ $n }}</td></tr>
                    @empty
                        <tr><td class="text-muted">No bookings yet.</td></tr>
                    @endforelse
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => new bootstrap.Tooltip(el));

Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
Chart.defaults.color = '#666666';
const grid = { color: '#e7e7e7' };
const hourly = @json($hourly);
new Chart(document.getElementById('hourlyChart'), {
    type: 'line',
    data: {
        labels: hourly.hours.map(h => (h % 12 || 12) + (h < 12 ? ' AM' : ' PM')),
        datasets: [{ label: 'Classes in session', data: hourly.hours.map(h => hourly.totals[h]),
            borderColor: '#257de0', backgroundColor: 'rgba(37,125,224,.12)', fill: true, borderWidth: 2,
            pointRadius: 4, pointHoverRadius: 6, tension: .25 }]
    },
    options: { plugins: { legend: { display: false }, tooltip: { mode: 'index', intersect: false } },
        interaction: { mode: 'index', intersect: false },
        scales: { y: { beginAtZero: true, grid, title: { display: true, text: 'classes (week total)' } }, x: { grid: { display: false } } } }
});

const days = @json(collect($dayTotals)->values());
new Chart(document.getElementById('dayChart'), {
    type: 'bar',
    data: { labels: days.map(d => d.name),
        datasets: [{ label: 'Rooms in use (%)', data: days.map(d => d.pct), backgroundColor: '#257de0', borderRadius: 4, maxBarThickness: 38 }] },
    options: { plugins: { legend: { display: false },
            tooltip: { callbacks: { label: c => `${c.parsed.y}% of room-slots busy · ${days[c.dataIndex].classes} classes` } } },
        scales: { y: { beginAtZero: true, grid, ticks: { callback: v => v + '%' } }, x: { grid: { display: false } } } }
});
</script>
@endpush
