<?php

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Shared\Support\ClientNetwork;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fortify has no limit for these forms of its own. Sign-in, two-factor codes and
 * password confirmation have one already.
 */
class ThrottleAccountForms
{
    /** Route name => [name of the count, attempts, seconds]. */
    private const LIMITS = [
        'register' => ['register', 5, 3600],
        'register.store' => ['register', 5, 3600],
        'password.email' => ['password-link', 10, 3600],
        'password.update' => ['password-reset', 10, 3600],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $limit = $request->isMethod('POST') ? (self::LIMITS[$request->route()?->getName()] ?? null) : null;

        if ($limit !== null) {
            [$name, $attempts, $seconds] = $limit;
            $key = $name.':'.ClientNetwork::key($request->ip());

            if (RateLimiter::tooManyAttempts($key, $attempts)) {
                abort(429, 'Too many attempts. Please try again later.');
            }
            RateLimiter::hit($key, $seconds);
        }

        return $next($request);
    }
}
