<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LocalDemo
{
    public function handle(Request $request, Closure $next)
    {
        if (! Auth::check() && app()->environment('local') && config('billing.demo') && in_array($request->ip(), ['127.0.0.1', '::1'], true) && in_array($request->getHost(), ['localhost', '127.0.0.1'], true) && ! session('signed_out')) {
            $demo = User::whereEmail('demo@example.test')->first();
            if ($demo) {
                Auth::login($demo);
            }
        }

        return $next($request);
    }
}
