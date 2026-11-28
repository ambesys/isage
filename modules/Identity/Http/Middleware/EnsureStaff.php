<?php

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin area gate: staff permission, an active account and confirmed two-factor
 * authentication (mandatory for staff, docs/SECURITY_PLAN.md).
 */
class EnsureStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->can('admin.access') || ! $user->isActive()) {
            abort(404); // do not reveal the admin area exists
        }

        if (! $user->hasConfirmedTwoFactor()) {
            return redirect()->route('app.settings.security')
                ->with('warning', 'Staff accounts must enable two-factor authentication before using the admin area.');
        }

        return $next($request);
    }
}
