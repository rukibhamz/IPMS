<?php

namespace App\Http\Middleware;

class Headers
{
    public function handle($request, $next)
    {
        $response = $next($request);
        $allowed = $request->is('request') || $request->is('w/*/request') ? implode(' ', config('billing.origins')) : '';
        $response->headers->set('Content-Security-Policy', "frame-ancestors 'self' ".$allowed."; object-src 'none'; base-uri 'self'");
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        if (! $request->is('api/*/services')) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }
}
