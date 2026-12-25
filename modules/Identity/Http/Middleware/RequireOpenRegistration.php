<?php

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Refuses new sign-ups while staff have closed registration (Admin → Settings). */
class RequireOpenRegistration
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('register', 'register.store') && ! settings('registration.open')) {
            return $request->expectsJson()
                ? response()->json(['message' => 'New sign-ups are closed at the moment.'], 403)
                : response()->view('auth.registration-closed', status: 403);
        }

        return $next($request);
    }
}
