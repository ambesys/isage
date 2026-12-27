<?php

namespace Modules\Platform\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cloudflare Turnstile verification. When no secret is configured (local
 * development, tests) or staff switched it off, verification is skipped; a honeypot field is always
 * checked regardless.
 */
class BotProtection
{
    public const HONEYPOT_FIELD = 'website_url_confirm';

    public function enabled(): bool
    {
        return settings('features.turnstile') && filled(config('services.turnstile.secret'));
    }

    public function siteKey(): ?string
    {
        return config('services.turnstile.site_key');
    }

    public function passes(Request $request): bool
    {
        if (filled($request->input(self::HONEYPOT_FIELD))) {
            return false;
        }

        if (! $this->enabled()) {
            return true;
        }

        try {
            $response = Http::asForm()->timeout(5)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => config('services.turnstile.secret'),
                'response' => (string) $request->input('cf-turnstile-response'),
                'remoteip' => $request->ip(),
            ]);

            return (bool) $response->json('success');
        } catch (\Throwable $e) {
            Log::warning('Turnstile verification unavailable', ['error' => $e->getMessage()]);

            return false; // fail closed
        }
    }
}
