<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DepartmentController extends Controller
{
    public function index()
    {
        $departments = Department::withCount(['schedules', 'users'])->orderBy('code')->get();
        return view('admin.departments.index', compact('departments'));
    }

    public function create()
    {
        return view('admin.departments.form', ['department' => new Department(['shift' => 'day', 'color' => '#2563eb', 'is_active' => true])]);
    }

    public function store(Request $request)
    {
        Department::create($this->validated($request));
        return redirect()->route('admin.departments.index')->with('success', 'Academic Program added.');
    }

    public function edit(Department $department)
    {
        return view('admin.departments.form', compact('department'));
    }

    public function update(Request $request, Department $department)
    {
        $department->update($this->validated($request, $department));
        return redirect()->route('admin.departments.index')->with('success', 'Academic Program updated.');
    }

    public function destroy(Department $department)
    {
        if ($department->schedules()->exists()) {
            return back()->with('error', 'This program has classes in the routine. Delete or move them first.');
        }
        $department->delete();
        return back()->with('success', 'Academic Program deleted.');
    }

    private function validated(Request $request, ?Department $department = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('departments')->ignore($department?->id)],
            'name' => ['required', 'string', 'max:150'],
            'shift' => ['required', Rule::in(['day', 'evening'])],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);
        $data['code'] = strtoupper($data['code']);
        $data['is_active'] = $request->boolean('is_active');
        return $data;
    }
}
