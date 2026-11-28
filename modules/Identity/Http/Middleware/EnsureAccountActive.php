<?php

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Suspended accounts are read-only (docs/NAVIGATION_AND_PERMISSIONS.md §7):
 * they can sign in, read their own data and sign out, but cannot create or
 * change anything.
 */
class EnsureAccountActive
{
    /** Routes a suspended member may still POST to. */
    private const ALLOWED_WHILE_SUSPENDED = ['logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->isActive() && ! $request->isMethodSafe()
            && ! in_array($request->route()?->getName(), self::ALLOWED_WHILE_SUSPENDED, true)) {
            abort(403, 'Your account is currently restricted. You can view your data but cannot make changes.');
        }

        return $next($request);
    }
}
