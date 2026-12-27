<?php

namespace Modules\Platform\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A list that staff closed in Admin → Settings answers "not found". */
class EnsureDirectoryOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(settings()->directoryOpen($request->path()), 404);

        return $next($request);
    }
}
