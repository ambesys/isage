<?php

namespace Modules\Platform\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Modules\Platform\Services\Analytics;
use Symfony\Component\HttpFoundation\Response;

/** A browser in which staff are or were signed in stays out of the statistics, also after they sign out. */
class LeaveStaffOutOfStatistics
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // After the request, so that it also works for the sign-in itself.
        if ($request->cookie(Analytics::STAFF_COOKIE) === null && $request->user()?->isStaff()) {
            Cookie::queue(Analytics::STAFF_COOKIE, 'yes', Analytics::NO_MINUTES);
        }

        return $response;
    }
}
