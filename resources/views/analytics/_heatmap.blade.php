{{-- Day × slot heatmap. Expects $heatmap, $slots, $days, $scope (from AnalyticsService::build). Optional $deptPicker (bool), $pickerDepartments, $pickerRoute --}}
@php
    $hmDept = $scope['department'] ?? null;
    $hmMax = max(1, $heatmap['max']);
    $hmRooms = $scope['rooms'] ?? 0;
    $hmPicker = $deptPicker ?? false;
    $hmLabels = $rowLabels ?? [];
    // Friday: free room-slots until 6:30 PM (Slot 1 – Evening 1) and after it (Evening 2 – 3)
    $hmFri = ['early' => [0, 0], 'late' => [0, 0]];
    foreach ($days as $d) {
        $isFri = $d === 'FRI' || (strlen($d) === 10 && \Carbon\Carbon::parse($d)->isFriday());
        if (! $isFri) {
            continue;
        }
        foreach ($slots as $sl) {
            $c = $heatmap['cells'][$d][$sl->id] ?? null;
            if (! $c || ! empty($c['break']) || ! empty($c['off'])) {
                continue;
            }
            $k = \App\Support\Time::toMinutes($sl->start_time) < 18 * 60 + 30 ? 'early' : 'late';
            $hmFri[$k][0] += max(0, $c['free']);
            $hmFri[$k][1] += $hmLabels ? ($c['rooms'] ?? $hmRooms) : $hmRooms;
        }
    }
    $hmFriSlots = fn ($k) => $slots->filter(fn ($sl) => (\App\Support\Time::toMinutes($sl->start_time) < 18 * 60 + 30) === ($k === 'early'))->pluck('label');
@endphp
<div class="card h-100 heat-card" @if($hmDept) style="--dept: {{ $hmDept->color }}" @endif>
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>
            <i class="bi bi-calendar3"></i>
            @if($hmDept)
                When are {!! $hmDept->badge() !!}'s rooms busy?
                <span class="fw-normal text-muted">({{ $hmLabels ? 'date' : 'day' }} × slot, % of its {{ $hmRooms }} {{ ($scope['basis'] ?? '') === 'allocated' ? 'allocated' : 'used' }} {{ Str::plural('room', $hmRooms) }} in use)</span>
            @else
                When are the rooms busy? <span class="fw-normal text-muted">({{ $hmLabels ? 'date' : 'day' }} × time slot, % of {{ $hmRooms }} rooms in use)</span>
            @endif
        </span>
        <span class="d-flex align-items-center gap-3">
            @if($hmPicker)
                <form method="GET" action="{{ $pickerRoute ?? url()->current() }}" class="d-print-none">
                    @foreach(request()->except(['department_id', 'focus']) as $k => $v)
                        @if(is_string($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
                    @endforeach
                    <select name="department_id" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Department">
                        @if($allOption ?? true)<option value="">All departments</option>@endif
                        @foreach($pickerDepartments as $pd)
                            <option value="{{ $pd->id }}" @selected($hmDept?->id === $pd->id)>{{ $pd->code }} — {{ $pd->name }}</option>
                        @endforeach
                    </select>
                </form>
            @endif
            <span class="small d-flex align-items-center gap-2 text-nowrap">
                <span class="heat-chip" style="background:#86efac;color:#14532d">Comfortable</span>
                <span class="heat-chip" style="background:#3b82f6;color:#fff">Moderate</span>
                <span class="heat-chip" style="background:#dc2626;color:#fff">High density</span>
                <span class="text-muted">· busiest {{ $heatmap['max'] }}%</span>
            </span>
        </span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table heat mb-0">
                <thead><tr><th></th>@foreach($slots as $sl)<th>{{ $sl->label }}<br><small class="text-muted fw-normal">{{ $sl->range() }}</small></th>@endforeach</tr></thead>
                <tbody>
                @foreach($days as $d)
                    <tr>
                        <th class="text-start text-nowrap">{{ $hmLabels[$d] ?? \App\Support\Days::name($d) }}</th>
                        @foreach($slots as $sl)
                            @php $c = $heatmap['cells'][$d][$sl->id]; @endphp
                            @if(! empty($c['break']))
                                <td class="cell break-cell" title="{{ $hmLabels[$d] ?? \App\Support\Days::name($d) }} {{ $c['slot_range'] }}: {{ $c['break'] }}, not counted">
                                    <i class="bi bi-moon-stars"></i><small>{{ $c['break'] }}</small>
                                </td>
                                @continue
                            @endif
                            @if(! empty($c['off']) && ! $c['occupied'])
                                <td class="cell off-cell" title="{{ $hmLabels[$d] ?? \App\Support\Days::name($d) }} {{ $c['slot_range'] }}: {{ ! empty($c['closed']) ? $c['closed'].', left out by the shift filter' : (! empty($c['after']) ? 'after '.\App\Support\Hours::eveningUntilLabel().', no class here: not counted' : 'outside '.$hmDept?->code."'s hours") }}, not counted">
                                    –<small>{{ ! empty($c['closed']) ? $c['closed'] : (! empty($c['after']) ? 'after '.\App\Support\Hours::eveningUntilLabel() : 'not its hours') }}</small>
                                </td>
                                @continue
                            @endif
                            <td class="cell {{ $c['pct'] > 100 ? 'over' : '' }}" style="background:{{ \App\Support\Heat::bg($c['pct']) }};color:{{ \App\Support\Heat::fg($c['pct']) }}"
                                data-bs-toggle="tooltip"
                                title="{{ $hmLabels[$d] ?? \App\Support\Days::name($d) }} {{ $c['slot_range'] }} — {{ $hmDept ? $c['occupied'].' '.$hmDept->code.' classes' : $c['rooms_in_use'].' rooms in use' }}, {{ $c['free'] }} of {{ $hmRooms }} {{ $hmDept ? 'its rooms' : 'rooms' }} free ({{ $c['level'] }})">
                                {{ $c['pct'] }}%<small>{{ $hmDept ? $c['occupied'].' / '.$hmRooms : $c['free'].' free' }}</small>
                            </td>
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if($hmFri['early'][1] + $hmFri['late'][1] > 0)
            <div class="d-flex flex-wrap gap-2 mt-2 small">
                <span class="fw-semibold align-self-center"><i class="bi bi-calendar-week me-1"></i>Friday free room-slots:</span>
                @foreach(['early' => 'until 6:30 PM', 'late' => 'after 6:30 PM'] as $k => $lbl)
                    @if($hmFri[$k][1])
                        <span class="mini-stat px-2 py-1 rounded border bg-body-tertiary" title="{{ $hmFriSlots($k)->implode(', ') }}">
                            <b>{{ $lbl }}</b> <span class="text-muted">({{ $hmFriSlots($k)->first() }} – {{ $hmFriSlots($k)->last() }})</span>:
                            <b class="text-success">{{ number_format(round($hmFri[$k][0])) }}</b> of {{ number_format($hmFri[$k][1]) }} free · {{ (int) round($hmFri[$k][0] / $hmFri[$k][1] * 100) }}%
                        </span>
                    @endif
                @endforeach
            </div>
        @endif
        <div class="legend-row mt-2">
            <span class="lg-title">Colour key:</span>
            @foreach(\App\Support\Heat::key() as [$sw, $lbl])
                <span><i class="lg-sw" style="{{ $sw }}"></i>{{ $lbl }}</span>
            @endforeach
            @if($hmDept)<span><i class="lg-sw outline"></i>over 100%: more classes than its rooms</span>@endif
            @if(! $hmDept && collect($heatmap['cells'])->flatten(1)->contains(fn ($c) => ! empty($c['closed'])))<span><i class="lg-sw off-sw"></i>left out by the shift filter (Day = Saturday–Thursday, 6 slots; Evening = Friday)</span>@endif
            @if($hmDept)<span><i class="lg-sw off-sw"></i>not {{ $hmDept->code }}'s hours ({{ $hmDept->shift === 'evening' ? 'Saturday–Thursday: evening programmes teach only on Friday' : 'Friday and after 5:20 PM' }}): not counted</span>@endif
            @if(collect($heatmap['cells'])->flatten(1)->contains(fn ($c) => ! empty($c['after']) && ! empty($c['off'])))<span><i class="lg-sw off-sw"></i>Friday after {{ \App\Support\Hours::eveningUntilLabel() }} (the counting limit): not part of the total; a room-slot here is added only when a class is held there. Saturday–Thursday after 5:20 PM is not counted at all: evening programmes teach only on Friday</span>@endif
            <span><i class="lg-sw break-sw"></i>Jumu'ah break (Friday 1:00–2:10): not a slot, not counted</span>
            <span class="text-muted">· the number under the % is {{ $hmDept ? 'classes / its rooms' : 'rooms still free' }}</span>
        </div>
        <div class="small text-muted mt-2">
            @if($hmDept)
                Each cell: {{ $hmDept->code }} classes in that slot ÷ the {{ $hmRooms }} {{ ($scope['basis'] ?? '') === 'allocated' ? 'rooms allocated to it' : 'rooms it uses (it has no allocation this semester)' }}.
                @if(($scope['outside'] ?? 0) > 0)
                    {{ $scope['outside'] }} of its classes are in rooms outside its allocation, so a slot can pass 100%.
                @endif
            @else
                Red = high density (peak, 80%+), blue = moderate, green = comfortable; a deeper shade = busier within the band. Pick a department to measure it against its own allocated rooms.
            @endif
            See exactly which rooms in the <a href="{{ route('timetable', array_filter(['department_id' => $hmDept?->id])) }}">timetable</a>.
        </div>
    </div>
</div>
