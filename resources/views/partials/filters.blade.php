{{-- Building / type filters shared by several pages. Expects $filters --}}
<div class="col-auto">
    <label class="form-label small mb-0">Building</label>
    <select name="building" class="form-select form-select-sm">
        <option value="">All buildings</option>
        @foreach(\App\Support\RoomCode::BUILDINGS as $k => $v)
            <option value="{{ $k }}" @selected(($filters['building'] ?? null) === $k)>{{ $v }}</option>
        @endforeach
    </select>
</div>
<div class="col-auto">
    <label class="form-label small mb-0">Room type</label>
    <select name="type" class="form-select form-select-sm">
        <option value="">Classrooms &amp; labs</option>
        <option value="classroom" @selected(($filters['type'] ?? null) === 'classroom')>Classrooms</option>
        <option value="lab" @selected(($filters['type'] ?? null) === 'lab')>Labs</option>
    </select>
</div>
