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
    // whole numbers on screen (odd/even-week labs are half a slot): idle is what is left, so the figures add up
    [$capOwn, $capOther] = [round($capOwn), round($capOther)];
    $capIdle = max(0, round($capTotal) - $capOwn - $capOther);
    $whole = fn ($tot, $own, $oth, $idle) => [round($tot), round($own), round($oth), max(0, round($tot) - round($own) - round($oth))];
    $capPct = fn ($v) => $capTotal ? round($v / $capTotal * 100, 1) : 0;
    $capSlots = $cap['slots']->count();
    $capDaySlots = $cap['slots']->where('shift', 'day')->count();
    $capEveSlots = $cap['slots']->where('shift', 'evening')->count();
    $capRows = ($showTable ?? false) && ! $capDept
        ? $cap['departments']->filter(fn ($r) => $r['window_cells'] > 0)->sortBy(fn ($r) => $r['department']->code, SORT_NATURAL | SORT_FLAG_CASE)->values()
        : collect();
    $fmt = fn ($v) => number_format(round($v));
    $capPeriod = $cap['period'] ?? null;
    $idlePctOf = fn ($r) => (int) round($r['idle_allocated'] / max(1, $r['window_cells']) * 100);
    // whole university: day hours (Sat–Thu) and evening hours (Friday) counted apart
    $capShifts = ! $byWindow ? collect($cap['summary']['shifts'] ?? [])->filter(fn ($x) => $x['total'] > 0) : collect();
    $shiftText = function ($k, $x) use ($capPeriod) {
        $days = $capPeriod
            ? $x['days'].' '.($k === 'day' ? Str::plural('Sat–Thu date', $x['days']) : Str::plural('Friday', $x['days']))
            : ($k === 'day' ? '6 days (Sat–Thu)' : 'Friday');
        return $x['rooms'].' rooms × '.$days.' × '.$x['slots_per_day'].' slots'
            .($k === 'evening' ? ' (until '.\App\Support\Hours::eveningUntilLabel().')' : '')
            .($x['extra'] ? ' + '.number_format($x['extra']).' after '.\App\Support\Hours::eveningUntilLabel().': only the room-'.Str::plural('slot', $x['extra']).' where a class is held' : '');
    };
@endphp
<div class="card capacity-card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-hourglass-split me-1 text-primary"></i>
            Room capacity: used vs idle{{ $capDept ? ' · '.$capDept->code : ' · whole university' }}</span>
        <span class="small text-muted fw-normal">{{ $capPeriod ? $capPeriod['label'].' ('.$capPeriod['days'].' '.Str::plural('day', $capPeriod['days']).')' : 'typical week' }} · 1 room-slot = 1 room × 1 time slot × 1 day</span>
    </div>
    <div class="card-body" data-cap-card>
        @php
            $bd = $byWindow ? ($capRow['breakdown'] ?? null) : ($cap['summary']['breakdown'] ?? null);
            // the first and last slot of the day in this scope's hours
            $edgeSlots = $byWindow && $capDept->shift !== 'evening' ? $cap['slots']->where('shift', 'day')->values() : $cap['slots']->values();
            $edgeText = $edgeSlots->count() > 2
                ? $edgeSlots->first()->label.' ('.$edgeSlots->first()->range().') and '.$edgeSlots->last()->label.' ('.$edgeSlots->last()->range().')'
                : null;
            if ($byWindow && $capDept->shift === 'evening') {
                $edgeText = 'the first and last slot of each day (Sat–Thu: Evening 1 and 3; Friday: the first and last slot)';
            }
            $modes = $bd && $edgeText ? ['all' => 'All slots', 'core' => 'Without first & last slot'] : ['all' => 'All slots'];
            // a tile's classroom and lab parts; with a percentage of that type's room-slots
            $split = function ($mode, $field) use ($bd, $fmt) {
                if (! $bd) {
                    return '';
                }
                $html = '<div class="kpi-parts">';
                foreach (['classroom' => 'Classrooms', 'lab' => 'Labs'] as $t => $label) {
                    if (! $bd['rooms'][$t]) {
                        continue;
                    }
                    $v = $bd[$t][$mode][$field];
                    $pct = $field === 'total' ? '' : '<span class="pct">'.round($v / max(1, $bd[$t][$mode]['total']) * 100).'%</span>';
                    $html .= '<div class="'.$t.'"><span>'.$label.'</span><span><b>'.e($fmt($v)).'</b>'.$pct.'</span></div>';
                }
                return $html.'</div>';
            };
        @endphp
        @if(count($modes) > 1)
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                <div class="btn-group btn-group-sm" role="group" aria-label="Hours counted">
                    @foreach($modes as $m => $label)
                        <button type="button" class="btn btn-outline-primary {{ $m === 'all' ? 'active' : '' }}" data-cap-mode-btn="{{ $m }}" aria-pressed="{{ $m === 'all' ? 'true' : 'false' }}">{{ $label }}</button>
                    @endforeach
                </div>
                <span class="small text-muted" data-cap-mode-note="core" hidden>Leaves out {{ $edgeText }}.</span>
            </div>
        @endif
        @foreach($modes as $mode => $modeLabel)
            @php
                if ($bd) {
                    $mt = $bd['all'][$mode];
                    [$mTotal, $mOwn, $mOther, $mIdle] = $whole($mt['total'], $mt['own'], $byWindow ? $mt['other'] : 0, $mt['idle']);
                } else {
                    [$mTotal, $mOwn, $mOther, $mIdle] = [$capTotal, $capOwn, $capOther, $capIdle];
                }
                $mPct = fn ($v) => $mTotal ? round($v / $mTotal * 100, 1) : 0;
                $splitRows = [];
                foreach ($bd ? ['classroom' => 'Classrooms', 'lab' => 'Labs', 'all' => 'All rooms'] : [] as $t => $tl) {
                    $v = $bd[$t][$mode];
                    [$v['total'], $v['own'], $v['other'], $v['idle']] = $whole($v['total'], $v['own'], $byWindow ? ($v['other'] ?? 0) : 0, $v['idle']);
                    $splitRows[] = [$t, $tl, $v, (int) round($v['idle'] / max(1, $v['total']) * 100)];
                }
            @endphp
            <div data-cap-mode="{{ $mode }}" @if($mode !== 'all') hidden @endif>
                <div class="row g-3 align-items-stretch mb-3">
                    <div class="col-6 col-lg-3"><div class="cap-tile">
                        <div class="label">Total room-slots</div><div class="value">{{ number_format($mTotal) }}</div>
                        <div class="hint">
                            @if($byWindow)
                                {{ $capRow['allocated_rooms'] }} allocated {{ Str::plural('room', $capRow['allocated_rooms']) }} × {{ $capDept->shift === 'evening' ? 'evening' : 'day' }}-shift hours{{ $capPeriod ? ' on '.$capPeriod['days'].' '.Str::plural('date', $capPeriod['days']) : '' }}
                            @elseif($capShifts->isNotEmpty())
                                {{ $capShifts->count() > 1
                                    ? 'Day (Sat–Thu) '.number_format($capShifts['day']['total']).' + Evening (Friday) '.number_format($capShifts['evening']['total']).', see below'
                                    : $shiftText($capShifts->keys()->first(), $capShifts->first()) }}
                            @else
                                {{ $cap['summary']['rooms'] }} rooms × {{ $capPeriod ? $capPeriod['days'].' '.Str::plural('date', $capPeriod['days']) : '7 days' }} × {{ $mode === 'core' ? $capSlots - 2 : $capSlots }} slots
                            @endif
                        </div>{!! $split($mode, 'total') !!}</div></div>
                    <div class="col-6 col-lg-3"><div class="cap-tile used">
                        <div class="label">Used{{ $byWindow ? ' by '.$capDept->code : '' }}</div><div class="value">{{ $fmt($mOwn) }}</div>
                        <div class="hint">{{ $mPct($mOwn) }}% of capacity</div>{!! $split($mode, 'own') !!}</div></div>
                    @if($byWindow)
                        <div class="col-6 col-lg-3"><div class="cap-tile other">
                            <div class="label">Used by other depts</div><div class="value">{{ $fmt($mOther) }}</div>
                            <div class="hint">{{ $mPct($mOther) }}% · in {{ $capDept->code }}'s rooms</div>{!! $split($mode, 'other') !!}</div></div>
                    @endif
                    <div class="col-6 col-lg-3"><div class="cap-tile idle">
                        <div class="label">Idle (unused)</div><div class="value">{{ $fmt($mIdle) }}</div>
                        <div class="hint">{{ $mPct($mIdle) }}% of capacity is empty</div>{!! $split($mode, 'idle') !!}</div></div>
                </div>

                @if($mode === 'all' && $capShifts->count() > 1)
                    <div class="row g-2 mb-3">
                        @foreach($capShifts as $k => $x)
                            @php $ip = (int) round($x['idle'] / max(1, $x['total']) * 100); @endphp
                            <div class="col-md-6"><div class="shift-part border rounded px-3 py-2 h-100 {{ $k }}">
                                <div class="d-flex justify-content-between align-items-baseline flex-wrap gap-1">
                                    <span class="fw-semibold"><i class="bi {{ $k === 'day' ? 'bi-sun' : 'bi-moon-stars' }} me-1"></i>{{ $k === 'day' ? 'Day shift · Saturday – Thursday' : 'Evening programmes · Friday' }}</span>
                                    <span class="small text-muted">{{ $shiftText($k, $x) }}</span>
                                </div>
                                <div class="d-flex flex-wrap gap-3 small mt-1">
                                    <span>Room-slots <b>{{ number_format($x['total']) }}</b></span>
                                    <span>Used <b class="text-primary">{{ number_format($x['used']) }}</b></span>
                                    <span>Idle <b>{{ number_format($x['idle']) }}</b> <span class="text-muted">({{ $ip }}%)</span></span>
                                </div>
                                <div class="bar-track mt-1"><div class="bar-fill idle-fill" style="width:{{ $ip }}%"></div></div>
                            </div></div>
                        @endforeach
                    </div>
                @endif

                <div class="cap-bar" role="img" aria-label="Used {{ $mPct($mOwn) }} percent, used by others {{ $mPct($mOther) }} percent, idle {{ $mPct($mIdle) }} percent">
                    <span class="seg used" style="width: {{ $mPct($mOwn) }}%" title="Used{{ $byWindow ? ' by '.$capDept->code : '' }}: {{ $fmt($mOwn) }} ({{ $mPct($mOwn) }}%)"></span>
                    @if($mOther > 0)<span class="seg other" style="width: {{ $mPct($mOther) }}%" title="Used by other departments: {{ $fmt($mOther) }} ({{ $mPct($mOther) }}%)"></span>@endif
                    <span class="seg idle" style="width: {{ $mPct($mIdle) }}%" title="Idle: {{ $fmt($mIdle) }} ({{ $mPct($mIdle) }}%)"></span>
                </div>

                @if($bd)
                    <div class="table-responsive mt-3">
                        <table class="table table-sm align-middle mb-0 cap-split">
                            <thead><tr>
                                <th>Rooms</th><th class="text-end">Count</th><th class="text-end">Room-slots</th>
                                <th class="text-end">Used{{ $byWindow ? ' by '.$capDept->code : '' }}</th>
                                @if($byWindow)<th class="text-end">Other depts</th>@endif
                                <th class="text-end">Idle</th><th style="min-width:9rem">Idle share</th>
                            </tr></thead>
                            <tbody>
                            @foreach($splitRows as [$t, $tl, $v, $ip])
                                <tr class="{{ $t === 'all' ? 'fw-semibold table-light' : '' }}">
                                    <td>@if($t === 'lab')<i class="bi bi-pc-display me-1 text-secondary"></i>@elseif($t === 'classroom')<i class="bi bi-easel me-1 text-secondary"></i>@endif{{ $tl }}</td>
                                    <td class="text-end">{{ $bd['rooms'][$t] }}</td>
                                    <td class="text-end">{{ number_format($v['total']) }}</td>
                                    <td class="text-end">{{ $fmt($v['own']) }}</td>
                                    @if($byWindow)<td class="text-end">{{ $fmt($v['other']) }}</td>@endif
                                    <td class="text-end">{{ number_format($v['idle']) }}</td>
                                    <td><div class="d-flex align-items-center gap-2"><div class="bar-track flex-grow-1"><div class="bar-fill idle-fill" style="width:{{ $ip }}%"></div></div><span class="small" style="width:2.6rem">{{ $ip }}%</span></div></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endforeach
        @once
            <script>
                document.addEventListener('click', function (e) {
                    var b = e.target.closest('[data-cap-mode-btn]');
                    if (!b) return;
                    var card = b.closest('[data-cap-card]'), m = b.getAttribute('data-cap-mode-btn');
                    card.querySelectorAll('[data-cap-mode-btn]').forEach(function (x) {
                        var on = x === b; x.classList.toggle('active', on); x.setAttribute('aria-pressed', on ? 'true' : 'false');
                    });
                    card.querySelectorAll('[data-cap-mode],[data-cap-mode-note]').forEach(function (x) {
                        x.hidden = (x.getAttribute('data-cap-mode') || x.getAttribute('data-cap-mode-note')) !== m;
                    });
                    try { localStorage.setItem('capMode', m); } catch (_) {}
                });
                document.addEventListener('DOMContentLoaded', function () {
                    var m; try { m = localStorage.getItem('capMode'); } catch (_) {}
                    if (m && m !== 'all') document.querySelectorAll('[data-cap-mode-btn="' + m + '"]').forEach(function (b) { b.click(); });
                });
            </script>
        @endonce

        <div class="legend-row mt-2">
            <span><i class="lg-sw cap-used"></i> Used{{ $byWindow ? ' by '.$capDept->code : ' (a class is running)' }}</span>
            @if($byWindow)<span><i class="lg-sw cap-other"></i> Used by another department</span>@endif
            <span><i class="lg-sw cap-idle"></i> Idle: room free, nobody using it</span>
        </div>
        <div class="small text-muted mt-2">
            @if($byWindow)
                {{ $capDept->code }}'s hours: {{ $capDept->shift === 'evening'
                    ? 'Friday until '.\App\Support\Hours::eveningUntilLabel().', plus any Friday class after it (Saturday–Thursday after 5:20 PM is not counted)'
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
                        <div class="small text-muted mb-1">By time slot ({{ $capDept->shift === 'evening' ? 'Friday only; Saturday–Thursday after 5:20 PM is not counted' : 'Sat–Thu' }})</div>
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
            @foreach($modes as $mode => $modeLabel)
                @php
                    // per department: [row, total, own, other, idle, idle classrooms, idle labs, rooms classroom, rooms lab]
                    $dRows = $capRows->map(function ($r) use ($mode) {
                        $b = $r['breakdown'] ?? null;
                        return $b
                            ? [$r, $b['all'][$mode]['total'], $b['all'][$mode]['own'], $b['all'][$mode]['other'], $b['all'][$mode]['idle'],
                               $b['classroom'][$mode]['idle'], $b['lab'][$mode]['idle'], $b['rooms']['classroom'], $b['rooms']['lab']]
                            : [$r, $r['window_cells'], $r['own_used'], $r['other_used'], $r['idle_allocated'], null, null, null, null];
                    })->map(fn ($x) => [$x[0], ...$whole($x[1], $x[2], $x[3], $x[4]), ...array_slice($x, 5)])->values(); // alphabetical by department code
                    $dSum = fn ($k) => $dRows->sum(fn ($x) => $x[$k] ?? 0);
                    $dPct = fn ($idle, $total) => (int) round($idle / max(1, $total) * 100);
                @endphp
                <div class="table-responsive mt-3" data-cap-mode="{{ $mode }}" @if($mode !== 'all') hidden @endif>
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr>
                            <th>Department</th><th class="text-end">Rooms</th><th class="text-end">Room-slots</th>
                            <th class="text-end">Used by dept</th><th class="text-end">Used by others</th>
                            <th class="text-end">Idle classrooms</th><th class="text-end">Idle labs</th>
                            <th class="text-end">Idle</th><th style="min-width:9rem">Idle share</th>
                        </tr></thead>
                        <tbody>
                        @foreach($dRows as [$r, $tot, $own, $oth, $idl, $idC, $idL, $nC, $nL])
                            <tr>
                                <td><span class="dept-swatch me-1" style="background:{{ $r['department']->color }}"></span><a href="{{ route('reports.department', $r['department']) }}" class="fw-semibold text-body">{{ $r['department']->code }}</a>
                                    <span class="small text-muted">{{ $r['department']->shift === 'evening' ? 'evening' : 'day' }}</span></td>
                                <td class="text-end" title="{{ $nC !== null ? $nC.' classrooms, '.$nL.' labs' : '' }}">{{ $r['allocated_rooms'] }}@if($nL)<span class="small text-muted"> ({{ $nL }} lab{{ $nL > 1 ? 's' : '' }})</span>@endif</td>
                                <td class="text-end">{{ number_format($tot) }}</td>
                                <td class="text-end">{{ $fmt($own) }}</td>
                                <td class="text-end">{{ $fmt($oth) }}</td>
                                <td class="text-end">{{ $idC !== null ? number_format($idC) : '–' }}</td>
                                <td class="text-end">{{ $idL !== null ? number_format($idL) : '–' }}</td>
                                <td class="text-end fw-semibold">{{ number_format($idl) }}</td>
                                <td><div class="d-flex align-items-center gap-2"><div class="bar-track flex-grow-1"><div class="bar-fill idle-fill" style="width:{{ $dPct($idl, $tot) }}%"></div></div><span class="small" style="width:2.6rem">{{ $dPct($idl, $tot) }}%</span></div></td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr class="fw-semibold">
                            <td>All allocated rooms</td><td class="text-end">{{ $capRows->sum('allocated_rooms') }}</td>
                            <td class="text-end">{{ number_format($dSum(1)) }}</td>
                            <td class="text-end">{{ $fmt($dSum(2)) }}</td><td class="text-end">{{ $fmt($dSum(3)) }}</td>
                            <td class="text-end">{{ number_format($dSum(5)) }}</td><td class="text-end">{{ number_format($dSum(6)) }}</td>
                            <td class="text-end">{{ number_format($dSum(4)) }}</td>
                            <td>{{ $dPct($dSum(4), $dSum(1)) }}% idle</td>
                        </tr></tfoot>
                    </table>
                </div>
            @endforeach
            <div class="small text-muted mt-1">Room-slots for each department = its allocated rooms × its own shift hours. A room shared by a day and an evening department is counted once for each shift.</div>
        @endif
    </div>
</div>
