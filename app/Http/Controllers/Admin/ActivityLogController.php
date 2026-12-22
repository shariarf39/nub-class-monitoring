<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Who did what and when. Super Admin only. */
class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        $f = $this->filters($request);
        $logs = $this->query($f)->with('user')->latest('id')->paginate(50)->withQueryString();

        $today = ActivityLog::where('created_at', '>=', today());
        $stats = [
            'today' => (clone $today)->count(),
            'users_today' => (clone $today)->whereNotNull('user_id')->distinct()->count('user_id'),
            'failed_today' => (clone $today)->where('action', 'login_failed')->count(),
            'changes_today' => (clone $today)->whereIn('action', ['created', 'updated', 'deleted', 'imported', 'approved', 'rejected', 'cancelled', 'activated'])->count(),
        ];

        return view('admin.activity.index', [
            'logs' => $logs,
            'f' => $f,
            'stats' => $stats,
            'users' => User::orderBy('name')->get(['id', 'name', 'role']),
        ]);
    }

    public function export(Request $request)
    {
        $f = $this->filters($request);
        $name = 'activity-log-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($f) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Time', 'User', 'Role', 'Action', 'Item', 'Description', 'Changes', 'IP']);
            $this->query($f)->latest('id')->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $l) {
                    fputcsv($out, [
                        $l->created_at->format('Y-m-d H:i:s'), $l->user_name ?? 'Guest', $l->user_role, $l->actionLabel(),
                        trim(($l->subjectLabel() ?? '').' '.($l->subject_id ? '#'.$l->subject_id : '')), $l->description,
                        $l->changes ? json_encode($l->changes, JSON_UNESCAPED_UNICODE) : '', $l->ip,
                    ]);
                }
            });
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv']);
    }

    private function filters(Request $request): array
    {
        $date = fn ($k) => $request->filled($k) ? rescue(fn () => Carbon::parse($request->input($k)), null, false) : null;
        return [
            'q' => trim((string) $request->input('q')),
            'user_id' => $request->integer('user_id') ?: null,
            'action' => array_key_exists((string) $request->input('action'), ActivityLog::ACTIONS) ? $request->input('action') : null,
            'subject' => array_key_exists((string) $request->input('subject'), ActivityLog::SUBJECTS) ? $request->input('subject') : null,
            'from' => $date('from'),
            'to' => $date('to'),
        ];
    }

    private function query(array $f): Builder
    {
        return ActivityLog::query()
            ->when($f['q'] !== '', fn ($q) => $q->where(fn ($q) => $q->where('description', 'like', '%'.$f['q'].'%')
                ->orWhere('user_name', 'like', '%'.$f['q'].'%')->orWhere('ip', 'like', $f['q'].'%')))
            ->when($f['user_id'], fn ($q, $id) => $q->where('user_id', $id))
            ->when($f['action'], fn ($q, $a) => $q->where('action', $a))
            ->when($f['subject'], fn ($q, $s) => $q->where('subject_type', $s))
            ->when($f['from'], fn ($q, $d) => $q->where('created_at', '>=', $d->copy()->startOfDay()))
            ->when($f['to'], fn ($q, $d) => $q->where('created_at', '<=', $d->copy()->endOfDay()));
    }
}
