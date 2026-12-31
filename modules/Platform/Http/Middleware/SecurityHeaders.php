<?php

namespace Modules\Platform\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Modules\Platform\Services\Analytics;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tells the browser what a page of this site may load and who may embed it.
 * It runs on error pages too, so it must not need the database.
 *
 * Every script is a file of our own, so inline scripts are refused altogether.
 * Inline styles are allowed: brand colours, the progress bar and animation steps use them.
 */
class SecurityHeaders
{
    /** Request attribute of the few pages that our own pages show in a frame. Other sites never can. */
    public const OWN_FRAME = 'own_frame';

    private const TURNSTILE = 'https://challenges.cloudflare.com';

    private const TAG_MANAGER = 'https://www.googletagmanager.com';

    /** Where Google Analytics sends its counts. */
    private const ANALYTICS = 'https://*.google-analytics.com https://*.analytics.google.com';

    /** 30 days. Raise it to a year once the site has run on HTTPS without trouble. */
    private const HTTPS_ONLY_SECONDS = 2592000;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;
        $isPage = $this->isPage($response);
        $ownFrame = $request->attributes->getBoolean(self::OWN_FRAME);

        $defaults = [
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), geolocation=(), microphone=(), payment=(), usb=()',
            // Staff see evidence documents in a frame on our own page. Pages are never framed, except OWN_FRAME.
            'X-Frame-Options' => $isPage && ! $ownFrame ? 'DENY' : 'SAMEORIGIN',
        ];

        // The local development server sends scripts from another port.
        if (! Vite::isRunningHot()) {
            $defaults['Content-Security-Policy'] = $isPage ? $this->pagePolicy($request->attributes->getBoolean(Analytics::LOADED), $ownFrame) : "frame-ancestors 'self'";
        }

        if ($request->isSecure()) {
            $defaults['Strict-Transport-Security'] = 'max-age='.self::HTTPS_ONLY_SECONDS;
        }

        foreach ($defaults as $name => $value) {
            if (! $headers->has($name)) {
                $headers->set($name, $value);
            }
        }

        return $response;
    }

    private function isPage(Response $response): bool
    {
        // Laravel adds the type of an ordinary page later, so "none yet" means a page.
        return str_contains((string) $response->headers->get('Content-Type', 'text/html'), 'text/html');
    }

    private function pagePolicy(bool $analytics, bool $ownFrame): string
    {
        $turnstile = filled(config('services.turnstile.site_key')) ? ' '.self::TURNSTILE : '';

        [$tags, $counts] = $analytics ? [' '.self::TAG_MANAGER, ' '.self::ANALYTICS] : ['', ''];

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self'".$turnstile.$tags,
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob:".$tags.$counts,
            "font-src 'self'",
            "connect-src 'self'".$tags.$counts,
            "frame-src 'self'".$turnstile.$tags,
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            $ownFrame ? "frame-ancestors 'self'" : "frame-ancestors 'none'",
        ]);
    }
}
