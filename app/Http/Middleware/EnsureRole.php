<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    /** Usage: ->middleware('role:super_admin,acad') */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if (! $user || ! $user->is_active) {
            return redirect()->route('login');
        }
        if ($roles && ! in_array($user->role, $roles, true)) {
            abort(403, 'You do not have permission to open this page.');
        }
        return $next($request);
    }
}
