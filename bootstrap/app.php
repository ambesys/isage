<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Modules\Platform\Http\Middleware\LeaveStaffOutOfStatistics;
use Modules\Platform\Http\Middleware\SecurityHeaders;
use Modules\Platform\Http\Middleware\ThrottlePerRoute;
use Modules\Platform\Services\MissingPages;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->web(append: [LeaveStaffOutOfStatistics::class]);
        // A new password signs out every other device.
        $middleware->authenticateSessions();
        $middleware->alias(['throttle' => ThrottlePerRoute::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // A redirect made by staff, or the usual "not found" page. This must never turn a 404 into an error.
        $exceptions->render(fn (NotFoundHttpException $e, Request $request) => rescue(fn () => app(MissingPages::class)->answer($request)));
    })->create();
