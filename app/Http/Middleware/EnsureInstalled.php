<?php

namespace App\Http\Middleware;

use App\Support\Installer;
use Closure;
use Illuminate\Http\Request;

class EnsureInstalled
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->is('up')) {
            return $next($request);
        }
        if (Installer::guarding()) {
            if ($request->is('install') || $request->is('install/*')) {
                return $next($request);
            }
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Install this application first.'], 503);
            }

            return redirect('/install');
        }
        abort_if($request->is('install') || $request->is('install/*'), 404);

        return $next($request);
    }
}
