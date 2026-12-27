<?php

namespace Modules\Platform\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;
use Modules\Shared\Support\ClientNetwork;

/**
 * Laravel counts every "throttle:10,60" of one member together. Then following
 * ten people would use up the allowance for reporting one. Here each route has
 * its own count. Visitors are counted by network, without storing the address. Named limiters choose their own keys and are not affected.
 */
class ThrottlePerRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();

        $who = $request->user() ? parent::resolveRequestSignature($request) : ClientNetwork::key($request->ip());

        return $who.'|'.implode(',', $route->methods()).'|'.$route->uri();
    }
}
