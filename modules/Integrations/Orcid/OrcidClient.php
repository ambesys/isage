<?php

namespace Modules\Integrations\Orcid;

use Illuminate\Http\Client\ConnectionException;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Integrations\Support\ProviderHttp;

/**
 * Proves that a member controls an ORCID iD, by letting them sign in at ORCID.
 * Off until the platform has ORCID membership (D8). It asks for the iD only,
 * and the access token that comes with it is thrown away. If the member asks for
 * it, the public part of the record is read too, which needs no token.
 */
class OrcidClient
{
    private const HOSTS = ['sandbox' => 'https://sandbox.orcid.org', 'production' => 'https://orcid.org'];

    private const PUBLIC_API = ['sandbox' => 'https://pub.sandbox.orcid.org', 'production' => 'https://pub.orcid.org'];

    /**
     * Needs the switch in Admin → Settings and both keys. Real iDs also need the date on which the
     * ORCID terms were reviewed. Sandbox iDs prove nothing, so the live site
     * never accepts them.
     */
    public function isEnabled(): bool
    {
        $config = config('integrations.orcid');

        return settings('features.orcid') && filled($config['client_id']) && filled($config['client_secret']) && match ($config['environment']) {
            'sandbox' => ! app()->isProduction(),
            'production' => filled($config['terms_reviewed_on']),
            default => false,
        };
    }

    public function signInUrl(string $state, string $returnTo): string
    {
        // Without prompt=login, ORCID silently uses whoever is still signed in there, which on a
        // shared computer can be someone else. ORCID supports it only with the scope "openid",
        // which allows the same as "/authenticate".
        return $this->host().'/oauth/authorize?'.http_build_query([
            'client_id' => config('integrations.orcid.client_id'), 'response_type' => 'code', 'scope' => 'openid', 'prompt' => 'login', 'redirect_uri' => $returnTo, 'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** The iD of whoever signed in. A code works once, so this is never tried again. */
    public function identify(string $code, string $returnTo): string
    {
        try {
            $response = ProviderHttp::make()->withoutRedirecting()->timeout(15)->acceptJson()->asForm()->post($this->host().'/oauth/token', [
                'client_id' => config('integrations.orcid.client_id'), 'client_secret' => config('integrations.orcid.client_secret'),
                'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $returnTo,
            ]);
        } catch (ConnectionException) {
            throw new OrcidUnavailable('ORCID did not answer.');
        }

        $orcid = $response->successful() ? $response->json('orcid') : null;

        return (is_string($orcid) ? IdentifierTypes::person()->normalise('orcid', $orcid) : null)
            ?? throw new OrcidUnavailable('ORCID answered without an iD (HTTP '.$response->status().').');
    }

    /**
     * What ORCID shows to everyone about this iD.
     *
     * @return array<string, mixed>
     */
    public function publicRecord(string $orcid): array
    {
        try {
            $response = ProviderHttp::make()->withoutRedirecting()->timeout(15)->acceptJson()->get(self::PUBLIC_API[config('integrations.orcid.environment')]."/v3.0/{$orcid}/record");
        } catch (ConnectionException) {
            throw new OrcidUnavailable('ORCID did not answer.');
        }
        $record = $response->successful() ? $response->json() : null;

        return is_array($record) ? $record : throw new OrcidUnavailable('ORCID gave no record (HTTP '.$response->status().').');
    }

    private function host(): string
    {
        return self::HOSTS[config('integrations.orcid.environment')];
    }
}
