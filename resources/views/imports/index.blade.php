@extends('layouts.app')
@section('title', 'Upload history')
@section('content')
<div class="d-flex justify-content-between align-items-end mb-3">
    <h3 class="page-title"><i class="bi bi-clock-history text-primary"></i> Routine upload history</h3>
    <a href="{{ route('imports.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-upload"></i> New upload</a>
</div>
<div class="card">
    <div class="card-body p-0">
        <table class="table table-sm table-hover mb-0 align-middle">
            <thead class="table-light"><tr><th>#</th><th>When</th><th>Semester</th><th>Program</th><th>File</th><th>Layout</th><th class="text-end">Classes</th><th class="text-end">Skipped</th><th>By</th><th></th></tr></thead>
            @forelse($batches as $b)
                <tr>
                    <td>{{ $b->id }}</td>
                    <td>{{ $b->created_at->format('d M Y H:i') }}</td>
                    <td>{{ $b->semester->name }}</td>
                    <td>{!! $b->department->badge() !!}</td>
                    <td><a href="{{ route('imports.show', $b) }}">{{ $b->filename }}</a></td>
                    <td>{{ $b->format }}</td>
                    <td class="text-end">{{ $b->schedules_count }}</td>
                    <td class="text-end">{{ $b->rows_skipped }}</td>
                    <td>{{ $b->user?->name ?? 'system' }}</td>
                    <td class="text-end">
                        <form method="POST" action="{{ route('imports.destroy', $b) }}" onsubmit="return confirm('Roll back this upload? All {{ $b->schedules_count }} classes it created will be removed.')">@csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger py-0"><i class="bi bi-arrow-counterclockwise"></i> Roll back</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="10" class="text-muted p-3">No uploads yet.</td></tr>
            @endforelse
        </table>
    </div>
</div>
<div class="mt-3">{{ $batches->links() }}</div>
@endsection
