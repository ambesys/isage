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

    /** Turnstile's own name for its answer. Errors use it too, so that they show below the check. */
    public const ANSWER_FIELD = 'cf-turnstile-response';

    public function enabled(): bool
    {
        return settings('features.turnstile') && filled(config('services.turnstile.secret'));
    }

    public function siteKey(): ?string
    {
        return config('services.turnstile.site_key');
    }

    /** The hidden field is filled in. Only a program does that. */
    public function caught(Request $request): bool
    {
        return filled($request->input(self::HONEYPOT_FIELD));
    }

    /** For a person who did not tick the box, or whose check ran out while they were writing. */
    public static function message(): string
    {
        return 'Please confirm that you are human: wait for the check above, or tick its box, and send the form again.';
    }

    public function passes(Request $request): bool
    {
        if ($this->caught($request)) {
            return false;
        }

        if (! $this->enabled()) {
            return true;
        }

        try {
            $response = Http::asForm()->timeout(5)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => config('services.turnstile.secret'),
                'response' => (string) $request->input(self::ANSWER_FIELD),
                'remoteip' => $request->ip(),
            ]);

            return (bool) $response->json('success');
        } catch (\Throwable $e) {
            Log::warning('Turnstile verification unavailable', ['error' => $e->getMessage()]);

            return false; // fail closed
        }
    }
}
