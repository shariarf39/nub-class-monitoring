{{-- Date-by-date use. Params: $dated (DateCapacityService::build result) --}}
@php
    $dtDept = $dated['department'];
    $dtRows = collect($dated['dates']);
    $dtLong = $dtRows->count() > 14;
@endphp
<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-calendar-range me-1 text-primary"></i> Date by date{{ $dtDept ? ' · '.$dtDept->code : '' }}</span>
        <span class="small text-muted fw-normal">
            {{ number_format($dated['totals']['classes']) }} classes held · {{ number_format($dated['totals']['cancelled']) }} cancelled ·
            {{ number_format($dated['totals']['bookings']) }} bookings · {{ number_format($dated['totals']['exams']) }} exams
        </span>
    </div>
    <div class="table-responsive" @if($dtLong) style="max-height: 460px; overflow:auto" @endif>
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light" style="position:sticky;top:0"><tr>
                <th>Date</th><th>Week</th><th class="text-end">Classes</th><th class="text-end">Cancelled</th><th class="text-end">Bookings</th><th class="text-end">Exams</th>
                <th class="text-end">Room-slots</th><th class="text-end">Used</th><th class="text-end">Idle</th><th style="min-width:10rem">Used / idle</th>
            </tr></thead>
            <tbody>
            @foreach($dtRows as $ds => $r)
                @php $u = $r['own'] + $r['other']; $p = $r['total'] ? round($u / $r['total'] * 100) : 0; @endphp
                <tr class="{{ $r['in_term'] ? '' : 'text-muted' }}">
                    <td class="text-nowrap"><a href="{{ route('timetable', array_filter(['date' => $ds, 'department_id' => $dtDept?->id])) }}" class="text-body fw-semibold">{{ $r['date']->format('D, d M Y') }}</a></td>
                    <td class="small">{{ $r['in_term'] ? $r['week'].' ('.$r['parity'].')' : 'outside term' }}</td>
                    <td class="text-end">{{ $r['classes'] }}</td>
                    <td class="text-end {{ $r['cancelled'] ? 'text-danger' : '' }}">{{ $r['cancelled'] }}</td>
                    <td class="text-end">{{ $r['bookings'] }}</td>
                    <td class="text-end">{{ $r['exams'] }}</td>
                    <td class="text-end">{{ number_format($r['total']) }}</td>
                    <td class="text-end">{{ number_format($u) }}</td>
                    <td class="text-end fw-semibold">{{ number_format($r['idle']) }}</td>
                    <td><div class="cap-bar" style="height:10px" title="{{ $p }}% used"><span class="seg used" style="width:{{ $r['total'] ? round($r['own'] / $r['total'] * 100, 1) : 0 }}%"></span>@if($r['other'])<span class="seg other" style="width:{{ round($r['other'] / $r['total'] * 100, 1) }}%"></span>@endif<span class="seg idle" style="width:{{ $r['total'] ? round($r['idle'] / $r['total'] * 100, 1) : 0 }}%"></span></div><small class="text-muted">{{ $p }}% used</small></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-white">
        @include('partials.legend', ['items' => array_values(array_filter([
            [['class' => 'cap-used'], $dtDept ? 'used by '.$dtDept->code : 'used'],
            $dtDept ? [['class' => 'cap-other'], 'used by another department'] : null,
            [['class' => 'cap-idle'], 'idle'],
            [['style' => 'background:#fff;border:1px solid #cbd5e1'], 'grey row = date outside the semester (no routine classes)'],
        ]))])
        @if($dated['outside_term'])<div class="small text-muted mt-1">{{ $dated['outside_term'] }} of the dates are outside the semester, so only bookings and exams count there.</div>@endif
    </div>
</div>
