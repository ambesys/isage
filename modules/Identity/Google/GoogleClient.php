<?php

namespace Modules\Identity\Google;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Sign-in at Google (OpenID Connect). Asks for the address and name only, and keeps no access token. */
class GoogleClient
{
    private const AUTHORIZE = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN = 'https://oauth2.googleapis.com/token';

    /** Seconds that the clocks may differ. */
    private const LEEWAY = 60;

    public function isEnabled(): bool
    {
        return settings('features.google') && ! settings()->isMissingKeys('features.google');
    }

    public function signInUrl(string $state, string $nonce, string $verifier, string $returnTo): string
    {
        return self::AUTHORIZE.'?'.http_build_query([
            'client_id' => config('integrations.google.client_id'), 'response_type' => 'code', 'scope' => 'openid email profile',
            'redirect_uri' => $returnTo, 'state' => $state, 'nonce' => $nonce,
            'code_challenge' => self::encode(hash('sha256', $verifier, true)), 'code_challenge_method' => 'S256',
            'prompt' => 'select_account', // always ask which account, also when only one is signed in
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** A code works once, so this is never tried again. */
    public function identify(string $code, string $nonce, string $verifier, string $returnTo): GooglePerson
    {
        try {
            $response = Http::withUserAgent('academic-platform/1.0')->connectTimeout(5)->timeout(15)->withoutRedirecting()->acceptJson()->asForm()->post(self::TOKEN, [
                'client_id' => config('integrations.google.client_id'), 'client_secret' => config('integrations.google.client_secret'),
                'grant_type' => 'authorization_code', 'code' => $code, 'code_verifier' => $verifier, 'redirect_uri' => $returnTo,
            ]);
        } catch (ConnectionException) {
            throw new GoogleUnavailable('Google did not answer.');
        }

        $token = $response->successful() ? $response->json('id_token') : null;
        if (! is_string($token)) {
            throw new GoogleUnavailable('Google answered without an ID token (HTTP '.$response->status().').');
        }

        return GooglePerson::fromClaims($this->claims($token, $nonce));
    }

    /**
     * The token comes straight from Google over TLS, which stands in for checking its
     * signature (OpenID Connect Core 3.1.3.7, point 6). Everything else is checked.
     *
     * @return array<string, mixed>
     */
    private function claims(string $token, string $nonce): array
    {
        $body = base64_decode(strtr(explode('.', $token)[1] ?? '', '-_', '+/'), true);
        $claims = is_string($body) ? json_decode($body, true) : null;

        $wrong = match (true) {
            ! is_array($claims) => 'unreadable',
            ! in_array($claims['iss'] ?? null, ['https://accounts.google.com', 'accounts.google.com'], true) => 'issuer',
            ($claims['aud'] ?? null) !== config('integrations.google.client_id') => 'audience',
            ! is_int($claims['exp'] ?? null) || $claims['exp'] < now()->timestamp - self::LEEWAY => 'expired',
            ! is_string($claims['nonce'] ?? null) || ! hash_equals($nonce, $claims['nonce']) => 'nonce',
            ! is_string($claims['sub'] ?? null) || $claims['sub'] === '' || strlen($claims['sub']) > 191 => 'subject',
            default => null,
        };

        return $wrong === null ? $claims : throw new GoogleUnavailable("The ID token was refused: {$wrong}.");
    }

    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
