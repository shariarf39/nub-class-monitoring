@extends('layouts.app')
@section('title', 'Room allocation')
@section('content')
<div class="d-flex justify-content-between align-items-end mb-3">
    <div><h3 class="page-title">Room allocation — {{ $semester?->name }}</h3>
        <div class="page-sub">Which department each room is given to, for the Day and the Evening shift. Used for "use of own rooms" in analytics.</div></div>
    <form method="GET" class="d-flex gap-2">
        <select name="building" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">All buildings</option>
            @foreach(\App\Support\RoomCode::BUILDINGS as $k => $v)<option value="{{ $k }}" @selected(request('building') === $k)>{{ $v }}</option>@endforeach
        </select>
    </form>
</div>
<div class="row g-3">
<div class="col-lg-9">
<form method="POST" action="{{ route('admin.allocations.save') }}" class="card">
    @csrf
    <div class="card-body p-0" style="max-height:72vh;overflow:auto">
        <table class="table table-sm mb-0 align-middle">
            <thead class="table-light sticky-top"><tr><th>Room</th><th>Seats</th><th>Day shift</th><th>Day note</th><th>Evening shift</th><th>Evening note</th></tr></thead>
            @foreach($rooms as $r)
                @php($a = $alloc->get($r->id, collect()))
                @php($day = $a->firstWhere('shift', 'day'))
                @php($eve = $a->firstWhere('shift', 'evening'))
                <tr>
                    <td class="fw-semibold">{{ $r->label() }} @if($r->type === 'lab')<small class="text-muted">lab</small>@endif</td>
                    <td>{{ $r->capacity }}</td>
                    @foreach(['day' => $day, 'evening' => $eve] as $shift => $row)
                        <td><select name="alloc[{{ $r->id }}][{{ $shift }}]" class="form-select form-select-sm">
                            <option value="">—</option>
                            @foreach($departments as $d)<option value="{{ $d->id }}" @selected($row?->department_id === $d->id)>{{ $d->code }}</option>@endforeach
                        </select></td>
                        <td><input name="alloc[{{ $r->id }}][{{ $shift }}_note]" value="{{ $row?->note }}" class="form-control form-control-sm" placeholder="Reserve…" style="width:110px"></td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    </div>
    <div class="card-footer bg-white text-end"><button class="btn btn-primary">Save allocation</button></div>
</form>
</div>
<div class="col-lg-3">
    <div class="card"><div class="card-header">Rooms per department</div>
        <div class="card-body p-0"><table class="table table-sm mb-0">
            <thead><tr><th></th><th class="text-end">Day</th><th class="text-end">Evening</th></tr></thead>
            @foreach($summary as $code => $n)<tr><td>{{ $code }}</td><td class="text-end">{{ $n['day'] }}</td><td class="text-end">{{ $n['evening'] }}</td></tr>@endforeach
        </table></div></div>
</div>
</div>
@endsection
