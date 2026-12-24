<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RoleBasedRedirect
{
    public function handle(Request $request, Closure $next)
    {
        if (!Auth::check()) {
            return $next($request);
        }

        $user = Auth::user();

        if ($request->routeIs('dashboard')) {
            return redirect()->route(
                $user->landingRoute(),
                $user->landingRouteParams()
            );
        }

        return $next($request);
    }
}