@php($legend = $departments ?? \App\Models\Department::orderBy('code')->get())
<div class="dept-legend small">
    <span class="text-muted me-1">Academic Program colours:</span>
    @foreach($legend as $d)
        <span class="badge" style="background:{{ $d->color }};color:{{ $d->textColor() }}" title="{{ $d->name }}">{{ $d->code }}</span>
    @endforeach
    <span class="badge" style="background:#111827">Booking</span>
    <span class="badge exam-badge"><i class="bi bi-pencil-square"></i> Exam</span>
    <span class="badge border text-success" style="background:#ecfdf5">Free</span>
    <span class="badge border text-secondary text-decoration-line-through" style="background:#fff;border-style:dashed !important">Cancelled</span>
    <span class="text-muted ms-2">· class chips use the colour of the program teaching · striped black = room booking · striped yellow = exam · green cell = free ·
        small tag beside a room = program it is allocated to (<i class="bi bi-moon-stars-fill"></i> evening shift)</span>
</div>
