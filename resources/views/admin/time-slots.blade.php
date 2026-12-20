@extends('layouts.app')
@section('title', 'Time slots')
@section('content')
<div class="row justify-content-center"><div class="col-lg-8">
<h3 class="page-title">Standard time slots</h3>
<p class="page-sub">Columns of the timetable and the unit of the analytics. Classes may still have any start/end time; a class counts in a slot when it covers at least 15 minutes of it. Clear a label to delete a slot.</p>
<form method="POST" action="{{ route('admin.time-slots.save') }}" class="card">
    @csrf
    <div class="card-body p-0">
        <table class="table mb-0 align-middle">
            <thead class="table-light"><tr><th>Label</th><th>Start</th><th>End</th><th>Shift</th></tr></thead>
            @foreach($slots as $s)
                <tr>
                    <td><input name="slots[{{ $s->id }}][label]" value="{{ $s->label }}" class="form-control form-control-sm"></td>
                    <td><input type="time" name="slots[{{ $s->id }}][start_time]" value="{{ substr($s->start_time,0,5) }}" class="form-control form-control-sm"></td>
                    <td><input type="time" name="slots[{{ $s->id }}][end_time]" value="{{ substr($s->end_time,0,5) }}" class="form-control form-control-sm"></td>
                    <td><select name="slots[{{ $s->id }}][shift]" class="form-select form-select-sm"><option value="day" @selected($s->shift==='day')>Day</option><option value="evening" @selected($s->shift==='evening')>Evening</option></select></td>
                </tr>
            @endforeach
            @foreach(range(1, 2) as $i)
                <tr class="table-light">
                    <td><input name="slots[new{{ $i }}][label]" class="form-control form-control-sm" placeholder="New slot"></td>
                    <td><input type="time" name="slots[new{{ $i }}][start_time]" class="form-control form-control-sm"></td>
                    <td><input type="time" name="slots[new{{ $i }}][end_time]" class="form-control form-control-sm"></td>
                    <td><select name="slots[new{{ $i }}][shift]" class="form-select form-select-sm"><option value="day">Day</option><option value="evening">Evening</option></select></td>
                </tr>
            @endforeach
        </table>
    </div>
    <div class="card-footer bg-white text-end"><button class="btn btn-primary">Save slots</button></div>
</form>
</div></div>
@endsection
