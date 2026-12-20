<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RoomAllocation;
use App\Models\Semester;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SemesterController extends Controller
{
    public function index()
    {
        $semesters = Semester::withCount(['schedules', 'bookings', 'allocations'])->orderByDesc('start_date')->get();
        return view('admin.semesters.index', compact('semesters'));
    }

    public function create()
    {
        return view('admin.semesters.form', [
            'semester' => new Semester(['year' => now()->year, 'term' => 'Spring']),
            'others' => Semester::orderByDesc('start_date')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $semester = Semester::create($data);

        if ($request->filled('copy_from')) {
            $rows = RoomAllocation::where('semester_id', $request->integer('copy_from'))->get();
            foreach ($rows as $a) {
                RoomAllocation::create([
                    'semester_id' => $semester->id, 'room_id' => $a->room_id, 'shift' => $a->shift,
                    'department_id' => $a->department_id, 'note' => $a->note,
                ]);
            }
        }
        if ($request->boolean('is_active')) {
            $semester->activate();
        }

        return redirect()->route('admin.semesters.index')->with('success', "{$semester->name} created.");
    }

    public function edit(Semester $semester)
    {
        return view('admin.semesters.form', ['semester' => $semester, 'others' => collect()]);
    }

    public function update(Request $request, Semester $semester)
    {
        $semester->update($this->validated($request, $semester));
        if ($request->boolean('is_active')) {
            $semester->activate();
        }
        return redirect()->route('admin.semesters.index')->with('success', 'Semester updated.');
    }

    public function destroy(Semester $semester)
    {
        if ($semester->is_active) {
            return back()->with('error', 'You cannot delete the active semester.');
        }
        $semester->delete();
        return back()->with('success', 'Semester deleted with its routines and bookings.');
    }

    public function activate(Semester $semester)
    {
        $semester->activate();
        session()->forget('semester_id');
        return back()->with('success', "{$semester->name} is now the active semester.");
    }

    private function validated(Request $request, ?Semester $semester = null): array
    {
        $data = $request->validate([
            'term' => ['required', Rule::in(Semester::TERMS)],
            'year' => ['required', 'integer', 'min:2000', 'max:2100',
                Rule::unique('semesters')->where('term', $request->input('term'))->ignore($semester?->id)],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], ['year.unique' => 'This semester already exists.']);
        $data['name'] = $data['term'].' '.$data['year'];
        return $data;
    }
}
