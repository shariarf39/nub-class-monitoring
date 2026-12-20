<?php

namespace App\Providers;

use App\Models\Booking;
use App\Models\Semester;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        View::composer('layouts.app', function ($view) {
            $user = Auth::user();
            $pending = 0;
            if ($user && ! $user->isVc()) {
                $deptIds = $user->managedDepartmentIds();
                $pending = Booking::query()
                    ->where(function ($q) use ($user, $deptIds) {
                        $q->whereRaw('1 = 0');
                        if ($user->hasGlobalAccess()) {
                            $q->orWhere('status', 'pending_acad');
                        }
                        if ($user->isDeptAdmin() || $user->isSuperAdmin()) {
                            $q->orWhere(fn ($q) => $q->where('status', 'pending_department')->whereIn('department_id', $deptIds));
                        }
                    })->count();
            }
            $view->with([
                'navSemesters' => Semester::orderByDesc('start_date')->get(),
                'navSemester' => Semester::current(),
                'navPending' => $pending,
            ]);
        });
    }
}
