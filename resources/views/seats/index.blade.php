@extends('layouts.app')
@section('title', 'Room fit analysis')
@section('content')
@php
    use App\Services\SeatCheckService;
    use App\Support\Days;
    use App\Support\Time;
    $S = SeatCheckService::STATUSES;
    $badge = fn (string $st) => '<span class="fit-badge fit-'.$st.'"><i class="bi bi-'.$S[$st][3].'"></i>'.e($S[$st][0]).'</span>';
    $bar = fn ($fill, $st) => $fill === null ? '<span class="text-muted small">—</span>'
        : '<div class="fit-bar" title="'.$fill.'% of seats"><span class="fit-'.$st.'" style="width:'.min(100, $fill).'%"></span></div><span class="small fw-semibold">'.$fill.'%</span>';
    $classList = function ($s) {
        return collect($s['classes'])->map(function ($m) {
            $c = $m['class'];
            $parts = $m['parts'] && count($m['parts']) > 1 ? ' <span class="text-muted">('.collect($m['parts'])->map(fn ($n, $k) => $k.' '.$n)->join(' + ').')</span>' : '';
            $tip = $m['title'] ? ' title="'.e($m['title']).'"' : '';
            $note = $m['note'] ? '<div class="fit-note"><i class="bi bi-info-circle me-1"></i>'.e($m['note']).'</div>' : '';
            $n = $m['students'] !== null ? '<span class="fit-n">'.$m['students'].'</span>' : '<span class="fit-n muted">?</span>';
            return '<div class="fit-class'.(! empty($m['duplicate']) ? ' opacity-50' : '').'"'.$tip.'><span class="dept-dot" style="background:'.e($c->department?->color ?? '#64748b').'"></span>'
                .'<strong>'.e($c->course_code).'</strong> '.e($c->section).' <span class="text-muted">· '.e($c->department?->code).'</span> '.$n.$parts.$note.'</div>';
        })->join('');
    };
    $q = fn (array $over) => route('seats.index', array_filter(array_merge(request()->only(['department_id', 'day', 'slot', 'shift', 'building', 'room_id', 'type', 'status', 'q']), $over), fn ($v) => $v !== null && $v !== ''));
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
        <div class="eyebrow mb-1">{{ $semester?->name ?? 'No semester' }} · Seat check</div>
        <h3 class="page-title"><i class="bi bi-clipboard2-pulse text-primary"></i> Room fit analysis</h3>
        <div class="page-sub">Registered students of every class against the seats of the room it is held in. Classes held together in one room add up.</div>
    </div>
    <div class="d-flex gap-2 d-print-none">
        @if(auth()->user()->canEditSchedules())
            <a href="{{ route('seats.enrollments') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-person-lines-fill me-1"></i>Registered students</a>
            <a href="{{ route('seats.import') }}" class="btn btn-primary btn-sm"><i class="bi bi-cloud-arrow-up me-1"></i>Bulk upload</a>
        @endif
        <a href="{{ route('seats.report', request()->except('page', 'status')) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-bar-chart-line me-1"></i>Detailed analysis</a>
        <button onclick="window.print()" class="btn btn-light btn-sm"><i class="bi bi-printer me-1"></i>Print</button>
    </div>
</div>

@if(! $data)
    <div class="alert alert-warning">No semester yet.</div>
@else

@include('seats._filters', ['route' => 'seats.index'])

<div class="fit-legend mb-3">
    @foreach(['over', 'near', 'ok', 'nodata'] as $st)
        <span>{!! $badge($st) !!} <span class="text-muted small">{{ $S[$st][1] }}</span></span>
    @endforeach
</div>

<div class="row g-3 mb-3">
    @foreach([['over', 'rose', 'exclamation-octagon'], ['near', 'amber', 'exclamation-triangle'], ['ok', 'green', 'check2-circle'], ['nodata', '', 'question-circle']] as [$st, $tone, $icon])
        <div class="col-6 col-xl-3">
            <a href="{{ $q(['status' => $st, 'page' => null]) }}#all-classes" class="text-decoration-none">
            <div class="kpi fit-kpi fit-kpi-{{ $st }} {{ ($f['status'] ?? null) === $st ? 'active' : '' }}">
                <span class="kpi-icon {{ $tone }}"><i class="bi bi-{{ $icon }}"></i></span>
                <div class="label">{{ $S[$st][0] }}</div>
                <div class="value">{{ number_format($data['counts'][$st] + ($st === 'nodata' ? $data['counts']['nocap'] : 0)) }}</div>
                <div class="hint">
                    @if($st === 'over') {{ number_format($data['excess']) }} students without a seat in total
                    @elseif($st === 'near') {{ SeatCheckService::NEAR }}–100% of the seats taken
                    @elseif($st === 'ok') of {{ number_format($data['checked']) }} room-times checked
                    @else no registration count{{ $data['counts']['nocap'] ? ' or seats unknown ('.$data['counts']['nocap'].')' : '' }}
                    @endif
                </div>
            </div></a>
        </div>
    @endforeach
</div>

@if($data['checked'])
<div class="card mb-3 fit-score-strip"><div class="card-body d-flex flex-wrap gap-4 align-items-center">
    <div><div class="small text-muted text-uppercase fw-semibold">Seat-fit score</div>
        <div class="d-flex align-items-baseline gap-2"><span class="fs-3 fw-bold">{{ $data['score'] }}%</span>
            @php $g = SeatCheckService::grade($data['score']); @endphp<span class="badge text-bg-{{ $g[2] }}">{{ $g[0] }} · {{ $g[1] }}</span></div>
        <div class="small text-muted">of checked room-times have a seat for everyone</div></div>
    <div><div class="small text-muted text-uppercase fw-semibold">Average fill</div><div class="fs-3 fw-bold">{{ $data['avg_fill'] }}%</div><div class="small text-muted">of the seats, when a class is on</div></div>
    <div><div class="small text-muted text-uppercase fw-semibold">Underused</div>
        <div class="fs-3 fw-bold"><a href="{{ $q(['status' => 'under', 'page' => null]) }}#all-classes" class="text-decoration-none">{{ $data['under'] }}</a></div>
        <div class="small text-muted">fit but under {{ SeatCheckService::UNDER }}% filled · {{ number_format($data['empty_seats']) }} empty seats</div></div>
    @if($data['best'] && $data['worst'] && $data['best']['department']->id !== $data['worst']['department']->id)
        <div class="ms-xl-auto d-flex flex-wrap gap-3">
            <div class="fit-callout good"><i class="bi bi-trophy-fill"></i><div><div class="small text-muted">Best fit</div>
                <strong>{{ $data['best']['department']->code }}</strong> · {{ $data['best']['score'] }}% fit, {{ $data['best']['over'] }} overloaded</div></div>
            <div class="fit-callout bad"><i class="bi bi-exclamation-diamond-fill"></i><div><div class="small text-muted">Needs attention</div>
                <strong>{{ $data['worst']['department']->code }}</strong> · {{ $data['worst']['score'] }}% fit, {{ $data['worst']['seatless'] }} students without a seat</div></div>
        </div>
    @endif
</div></div>
@endif

@if(! $data['sections'])
    <div class="alert alert-info"><i class="bi bi-info-circle me-1"></i>
        No registered-student counts for {{ $departments->count() === 1 ? $departments->first()->code : 'these departments' }} in {{ $semester->name }} yet.
        @if(auth()->user()->canEditSchedules()) <a href="{{ route('seats.import') }}">Upload the list</a> and the check runs on its own.@endif
    </div>
@endif

{{-- ---------------------------------------------------------------- move plan --}}
<div class="card mb-4 fit-plan-card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-arrow-left-right me-1 text-danger"></i> Overloaded classes and where to move them</span>
        <span class="small text-muted fw-normal">A free room at the same time, same kind (lab / classroom), enough seats; the department's own rooms and the same building first, then the smallest room that fits. Each room is offered once.</span>
    </div>
    @if($data['overloaded']->isEmpty())
        <div class="card-body text-success"><i class="bi bi-check-circle-fill me-1"></i> No class has more students than seats{{ $data['checked'] ? '' : ' (nothing could be checked yet)' }}.</div>
    @else
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 fit-table">
            <thead class="table-light"><tr>
                <th>When</th><th>Now in</th><th>Class</th><th class="text-end">Students</th><th class="text-end">Over by</th><th style="min-width:280px">Move to</th>
            </tr></thead>
            <tbody>
            @foreach($data['overloaded'] as $s)
                <tr class="fit-row-over">
                    <td class="text-nowrap"><strong>{{ Days::short($s['day']) }}</strong> {{ Time::range($s['start'], $s['end']) }}
                        @if($s['week'] !== 'all')<span class="badge text-bg-light border">{{ $s['week'] }} weeks</span>@endif</td>
                    <td class="text-nowrap"><a href="{{ route('rooms.show', $s['room']) }}" class="fw-semibold">{{ $s['room']->label() }}</a>
                        <div class="small text-muted">{{ $s['seats'] }} seats · {{ $s['room']->type }}</div></td>
                    <td>{!! $classList($s) !!}</td>
                    <td class="text-end fw-bold">{{ $s['students'] }}@if($s['partial'])<span class="text-muted" title="Some classes in this room have no count">+?</span>@endif</td>
                    <td class="text-end"><span class="fit-over-n">+{{ $s['excess'] }}</span><div class="small text-muted">{{ $s['fill'] }}%</div></td>
                    <td>
                        @if($s['plan'])
                            <div class="fit-move"><i class="bi bi-arrow-right-circle-fill text-success me-1"></i>
                                <a href="{{ route('rooms.show', $s['plan']['room']) }}" class="fw-semibold">{{ $s['plan']['room']->label() }}</a>
                                <span class="text-muted">· {{ $s['plan']['room']->capacity }} seats, {{ $s['plan']['spare'] }} spare</span>
                                @if($s['plan']['own'])<span class="badge text-bg-primary-subtle text-primary-emphasis border">own room</span>@endif
                                @if($s['plan']['after'])<div class="fit-note"><i class="bi bi-link-45deg me-1"></i>free once {{ $s['plan']['after'] }} moves out of it (see its row)</div>@endif
                            </div>
                            @if($s['alternatives'])
                                <div class="small text-muted mt-1">Also free:
                                    @foreach($s['alternatives'] as $a){{ $a['room']->label() }} ({{ $a['room']->capacity }}){{ $a['own'] ? ' · own' : '' }}@if(! $loop->last), @endif @endforeach
                                </div>
                            @endif
                        @elseif($s['swap'])
                            <div class="fit-move"><i class="bi bi-arrow-repeat text-primary me-1"></i>Swap rooms with
                                <strong>{{ collect($s['swap']['with'])->map(fn ($c) => trim($c->course_code.' '.$c->section).' ('.$c->department?->code.')')->join(', ') }}</strong>
                                in <a href="{{ route('rooms.show', $s['swap']['room']) }}" class="fw-semibold">{{ $s['swap']['room']->label() }}</a>
                                <span class="text-muted">· {{ $s['swap']['room']->capacity }} seats; their {{ $s['swap']['students'] }} students fit in {{ $s['room']->label() }}</span>
                            </div>
                        @else
                            <div class="text-danger small"><i class="bi bi-x-circle me-1"></i>No free {{ $s['room']->type === 'lab' ? 'lab' : 'classroom' }} with {{ $s['students'] }}+ seats at this time.</div>
                            @if($s['times'])
                                <div class="small mt-1"><i class="bi bi-clock-history text-primary me-1"></i>Move to another time:</div>
                                <ul class="fit-times">
                                    @foreach($s['times'] as $t)
                                        <li><strong>{{ Days::short($t['day']) }} {{ $t['slot']->range() }}</strong> in
                                            <a href="{{ route('rooms.show', $t['room']) }}">{{ $t['room']->label() }}</a> <span class="text-muted">({{ $t['room']->capacity }} seats)</span>
                                            @if($t['own'])<span class="badge text-bg-primary-subtle text-primary-emphasis border">own room</span>@endif</li>
                                    @endforeach
                                </ul>
                                <div class="fit-note">The batch and the teacher have no other class then.</div>
                            @else
                                <div class="small text-muted">No time in the week has such a room free with the batch and teacher free. Split the section.</div>
                            @endif
                            @if($s['biggest'])
                                <div class="fit-note mt-1">Or split: the biggest free {{ $s['room']->type }} now is {{ $s['biggest']->label() }} ({{ $s['biggest']->capacity }} seats), {{ $s['students'] - $s['biggest']->capacity }} short.</div>
                            @endif
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>

<div class="row g-3 mb-4">
    {{-- ---------------------------------------------------------------- by department --}}
    <div class="col-xl-6">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between"><span><i class="bi bi-building me-1 text-primary"></i> By department</span>
                <span class="small text-muted fw-normal">score = % of checked classes with a seat for everyone · # = rank</span></div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light"><tr><th title="Rank by seat-fit score">#</th><th>Department</th><th class="text-end">Score</th><th class="text-end">Classes</th>
                        <th class="text-end text-danger">Over</th><th class="text-end text-warning-emphasis">Full</th><th class="text-end text-success">Fits</th><th class="text-end">No data</th><th style="min-width:120px"></th></tr></thead>
                    <tbody>
                    @php
                        $deptShown = $data['departments']->filter(fn ($r) => $r['has_data'] || $r['over'] + $r['near'] + $r['ok'] > 0);
                        $deptMissing = $data['departments']->reject(fn ($r) => $r['has_data']);
                    @endphp
                    @forelse($deptShown as $r)
                        @php $checked = $r['over'] + $r['near'] + $r['ok']; @endphp
                        <tr>
                            <td class="text-muted small">{{ $r['rank'] ?? '—' }}</td>
                            <td><a href="{{ $q(['department_id' => $r['department']->id]) }}" class="fw-semibold text-decoration-none"><span class="dept-dot" style="background:{{ $r['department']->color }}"></span>{{ $r['department']->code }}</a>
                                @unless($r['has_data'])<div class="small text-muted">list not uploaded</div>@endunless</td>
                            <td class="text-end text-nowrap">@if($r['grade'])<span class="badge text-bg-{{ $r['grade'][2] }}" title="{{ $r['grade'][1] }}">{{ $r['grade'][0] }}</span> {{ $r['score'] }}%@else<span class="text-muted">—</span>@endif</td>
                            <td class="text-end">{{ $r['classes'] }}</td>
                            <td class="text-end fw-semibold {{ $r['over'] ? 'text-danger' : 'text-muted' }}">{{ $r['over'] }}</td>
                            <td class="text-end {{ $r['near'] ? 'text-warning-emphasis' : 'text-muted' }}">{{ $r['near'] }}</td>
                            <td class="text-end {{ $r['ok'] ? 'text-success' : 'text-muted' }}">{{ $r['ok'] }}</td>
                            <td class="text-end text-muted">{{ $r['nodata'] + $r['nocap'] }}</td>
                            <td>
                                @if($checked)
                                    <div class="fit-stack" title="{{ $r['over'] }} over · {{ $r['near'] }} full · {{ $r['ok'] }} fit">
                                        <span class="fit-over" style="width:{{ $r['over'] * 100 / $r['classes'] }}%"></span><span class="fit-near" style="width:{{ $r['near'] * 100 / $r['classes'] }}%"></span><span class="fit-ok" style="width:{{ $r['ok'] * 100 / $r['classes'] }}%"></span>
                                    </div>
                                @else <span class="small text-muted">—</span> @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-muted text-center py-3">No registration list uploaded yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if($deptMissing->isNotEmpty())
                <div class="card-footer small text-muted"><i class="bi bi-hourglass-split me-1"></i>List not uploaded yet:
                    {{ $deptMissing->map(fn ($r) => $r['department']->code)->join(', ') }}
                    @if(auth()->user()->canEditSchedules()) · <a href="{{ route('seats.import') }}">upload</a>@endif
                </div>
            @endif
        </div>
    </div>
    {{-- ---------------------------------------------------------------- by room --}}
    <div class="col-xl-6">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between"><span><i class="bi bi-door-open me-1 text-primary"></i> By room</span>
                <span class="small text-muted fw-normal">most crowded first</span></div>
            <div class="table-responsive fit-room-scroll">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light"><tr><th>Room</th><th class="text-end">Seats</th><th class="text-end">Most students</th>
                        <th class="text-end text-danger">Over</th><th class="text-end text-warning-emphasis">Full</th><th style="min-width:130px">Fullest</th></tr></thead>
                    <tbody>
                    @forelse($data['rooms'] as $r)
                        @php $st = $r['over'] ? 'over' : ($r['near'] ? 'near' : ($r['max_fill'] !== null ? 'ok' : 'nodata')); @endphp
                        <tr>
                            <td class="text-nowrap"><a href="{{ route('rooms.show', $r['room']) }}" class="fw-semibold">{{ $r['room']->label() }}</a>
                                @if($r['room']->type === 'lab')<span class="badge text-bg-light border">lab</span>@endif</td>
                            <td class="text-end">{{ $r['room']->capacity ?? '—' }}</td>
                            <td class="text-end">{{ $r['max_students'] ?? '—' }}</td>
                            <td class="text-end fw-semibold {{ $r['over'] ? 'text-danger' : 'text-muted' }}">{{ $r['over'] }}</td>
                            <td class="text-end {{ $r['near'] ? 'text-warning-emphasis' : 'text-muted' }}">{{ $r['near'] }}</td>
                            <td class="text-nowrap">{!! $bar($r['max_fill'], $st) !!}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-muted text-center py-3">No rooms.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- ---------------------------------------------------------------- every class --}}
<div class="card" id="all-classes">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-list-check me-1 text-primary"></i> Every class, room by room</span>
        <span class="d-flex flex-wrap gap-1 d-print-none">
            <a href="{{ $q(['status' => null, 'page' => null]) }}#all-classes" class="period-pill small {{ empty($f['status']) ? 'active' : '' }}">All {{ $data['sittings'] }}</a>
            @foreach($S as $k => $v)
                @if($data['counts'][$k])
                    <a href="{{ $q(['status' => $k, 'page' => null]) }}#all-classes" class="period-pill small {{ ($f['status'] ?? null) === $k ? 'active' : '' }}">{{ $v[0] }} {{ $data['counts'][$k] }}</a>
                @endif
            @endforeach
        </span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0 fit-table">
            <thead class="table-light"><tr><th>Status</th><th>When</th><th>Room</th><th>Class</th><th class="text-end">Students</th><th class="text-end">Seats</th><th style="min-width:130px">Filled</th></tr></thead>
            <tbody>
            @forelse($rows as $s)
                <tr class="fit-row-{{ $s['status'] }}">
                    <td>{!! $badge($s['status']) !!}</td>
                    <td class="text-nowrap"><strong>{{ Days::short($s['day']) }}</strong> {{ Time::range($s['start'], $s['end']) }}
                        @if($s['week'] !== 'all')<span class="badge text-bg-light border">{{ $s['week'] }}</span>@endif</td>
                    <td class="text-nowrap"><a href="{{ route('rooms.show', $s['room']) }}">{{ $s['room']->label() }}</a>
                        @if($s['room']->type === 'lab')<span class="badge text-bg-light border">lab</span>@endif</td>
                    <td>{!! $classList($s) !!}</td>
                    <td class="text-end fw-semibold">{{ $s['students'] ?? '—' }}@if($s['partial'])<span class="text-muted" title="Some classes in this room have no count">+?</span>@endif</td>
                    <td class="text-end">{{ $s['seats'] ?? '—' }}</td>
                    <td class="text-nowrap">{!! $bar($s['fill'], $s['status']) !!}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-muted text-center py-3">Nothing matches the filters.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($rows->hasPages())<div class="card-footer d-print-none">{{ $rows->withQueryString()->fragment('all-classes')->links() }}</div>@endif
</div>
@endif
@endsection
