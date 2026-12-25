<?php

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fortify's registration route has no limiter of its own: cap sign-ups per IP.
 */
class ThrottleRegistration
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST') && $request->routeIs('register.store', 'register')) {
            $key = 'register:'.$request->ip();
            if (RateLimiter::tooManyAttempts($key, 5)) {
                abort(429, 'Too many registration attempts. Please try again later.');
            }
            RateLimiter::hit($key, 3600);
        }

        return $next($request);
    }
}
