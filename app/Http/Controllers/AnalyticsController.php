<?php

namespace App\Http\Controllers;

use App\Models\Semester;
use App\Services\AnalyticsService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsController extends Controller
{
    public function index(Request $request, AnalyticsService $analytics, \App\Services\DateCapacityService $dateCapacity)
    {
        $semester = Semester::current();
        if (! $semester) {
            return redirect()->route('admin.semesters.create')->with('error', 'Create a semester first.');
        }
        $filters = $this->filters($request);
        $data = $analytics->build($semester, $filters);
        $f = \App\Support\DashFilters::from($request);
        $dated = $f['dated'] ? $dateCapacity->build($semester, $f['from'], $f['to'], $filters) : null;

        return view('analytics.index', $data + [
            'f' => $f,
            'dated' => $dated,
            'capView' => $dated ? \App\Services\DateCapacityService::asCapacity($dated) : null,
            'semester' => $semester,
            'cap' => $data,
            'filters' => $filters,
            'allDepartments' => \App\Models\Department::when($this->ownDepartments($request), fn ($q, $ids) => $q->whereIn('id', $ids))->orderBy('code')->get(),
            'ownOnly' => $this->ownDepartments($request) !== null,
            'myDepartmentIds' => $request->user()->managedDepartmentIds(),
        ]);
    }

    private function filters(Request $request): array
    {
        $f = \App\Support\DashFilters::from($request);
        return array_intersect_key($f, array_flip(['building', 'type', 'shift', 'department_id']));
    }

    /** Department heads only see their own department(s); null = may see everything. */
    private function ownDepartments(Request $request): ?array
    {
        $u = $request->user();
        return $u->isDeptAdmin() && ! $u->hasGlobalAccess() ? $u->managedDepartmentIds() : null;
    }

    public function export(Request $request, string $type, AnalyticsService $analytics): StreamedResponse
    {
        $semester = Semester::current();
        abort_unless($semester, 404);
        $filters = $this->filters($request);
        $data = $analytics->build($semester, $filters);
        $name = str($semester->name)->slug().($data['scope']['department'] ? '-'.str($data['scope']['department']->code)->slug() : '').'-'.$type.'.csv';

        return response()->streamDownload(function () use ($type, $data) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
            if ($type === 'rooms') {
                fputcsv($out, ['Room', 'Building', 'Type', 'Capacity', 'Classes/week', 'Hours/week', 'Occupied slots', 'Utilisation %']);
                foreach ($data['rooms'] as $r) {
                    fputcsv($out, [$r['room']->label(), $r['room']->building, $r['room']->type, $r['room']->capacity, $r['classes'], $r['hours'], $r['occupied'], $r['pct']]);
                }
            } elseif ($type === 'departments') {
                fputcsv($out, ['Rank', 'Academic Program', 'Classes/week', 'Sections', 'Faculty', 'Contact hours', 'Allocated rooms', 'Rooms used', 'Allocated-room utilisation %', 'Classes in own rooms %', 'Idle allocated slots', 'Room clashes', 'Score']);
                foreach ($data['departments'] as $d) {
                    fputcsv($out, [$d['rank'], $d['department']->code, $d['classes'], $d['sections'], $d['faculty'], $d['hours'], $d['allocated_rooms'], $d['rooms_used'], $d['alloc_util'], $d['in_own_rooms'], $d['idle_allocated'], $d['clashes'], $d['score']]);
                }
            } else {
                fputcsv($out, array_merge(['Day'], $data['slots']->map(fn ($s) => $s->label.' '.$s->range())->all()));
                foreach ($data['heatmap']['cells'] as $day => $bySlot) {
                    fputcsv($out, array_merge([$day], array_map(fn ($c) => empty($c['break']) ? $c['pct'].'%' : 'break', array_values($bySlot))));
                }
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv']);
    }
}
