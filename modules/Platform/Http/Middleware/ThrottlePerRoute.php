<?php

namespace Modules\Platform\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * Laravel counts every "throttle:10,60" of one member together. Then following
 * ten people would use up the allowance for reporting one. Here each route has
 * its own count. Named limiters choose their own keys and are not affected.
 */
class ThrottlePerRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();

        return parent::resolveRequestSignature($request).'|'.implode(',', $route->methods()).'|'.$route->uri();
    }
}
