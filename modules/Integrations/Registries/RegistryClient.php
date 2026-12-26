<?php

namespace Modules\Integrations\Registries;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Integrations\Support\ProviderHttp;
use Throwable;

/**
 * One request to a public registry while a person waits: short timeouts, our
 * own limit below the provider's, and a cache. It sends the search only,
 * nothing about who is searching.
 */
final class RegistryClient
{
    /**
     * @param  array<string, scalar>  $query
     * @return array<string, mixed>|null null when the registry has no such record
     *
     * @throws RegistryUnavailable
     */
    public function get(string $provider, string $path, array $query = []): ?array
    {
        $config = config("integrations.{$provider}");
        if (! ($config['enabled'] ?? false)) {
            throw new RegistryUnavailable($provider);
        }

        $cacheKey = 'registry:'.hash('sha256', $provider.'|'.$path.'|'.json_encode($query));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached['body'];
        }

        $limit = 'registry:'.$provider;
        if (RateLimiter::tooManyAttempts($limit, $config['per_minute'])) {
            throw new RegistryUnavailable($provider);
        }
        RateLimiter::hit($limit);

        try {
            $response = ProviderHttp::make()->connectTimeout(3)->timeout(6)->acceptJson()
                ->get($config['url'].$path, $query + array_filter(['api_key' => $config['key'] ?? null]));
        } catch (Throwable $e) {
            // The message can hold the address with the key, so it is not logged.
            Log::warning('Registry lookup failed', ['provider' => $provider, 'error' => $e::class]);
            throw new RegistryUnavailable($provider);
        }

        $body = $response->status() === 404 ? null : $response->json();
        if ($response->status() !== 404 && (! $response->successful() || ! is_array($body))) {
            Log::warning('Registry lookup failed', ['provider' => $provider, 'status' => $response->status()]);
            throw new RegistryUnavailable($provider);
        }

        Cache::put($cacheKey, ['body' => $body], $body === null ? now()->addHours(6) : now()->addDays(7));

        return $body;
    }

    /** Text from a registry is data from outside: one line, no markup, limited length. */
    public static function text(mixed $value, int $max = 300): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode($value, ENT_QUOTES | ENT_HTML5))));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    public static function website(mixed $value): ?string
    {
        return is_string($value) && mb_strlen($value) <= 500 && preg_match('~^https?://~i', $value) && filter_var($value, FILTER_VALIDATE_URL) ? $value : null;
    }
}
