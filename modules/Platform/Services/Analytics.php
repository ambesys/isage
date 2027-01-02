<?php

namespace Modules\Platform\Services;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Google Tag Manager, only on general pages. Where the law wants consent first, and where
 * we do not know the country, only after the visitor said yes. Elsewhere until they say no.
 *
 * Pages with personal data or codes in them or in their address never load it:
 * profiles, verification, search, forms for accounts and messages, and everything
 * behind the sign-in (/app and /admin). Members are counted on general pages like any
 * other visitor, and nothing tells Google who they are.
 */
class Analytics
{
    public const COOKIE = 'cookie_choice';

    /** Set in browsers of staff, whose own visits would distort the numbers. */
    public const STAFF_COOKIE = 'staff_browser';

    /** Half a year for a yes, then we ask again. A no lasts as long as browsers allow, because not everyone is asked again. */
    public const YES_MINUTES = 60 * 24 * 180;

    public const NO_MINUTES = 60 * 24 * 400;

    /**
     * Countries and territories where we ask first: the EU and EEA, the United Kingdom and
     * Switzerland with their territories, and others whose privacy law is based on consent.
     * Kept wide on purpose. A lawyer has not checked this list yet.
     */
    private const CONSENT_FIRST = [
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE',
        'IS', 'LI', 'NO', 'AX', 'GF', 'GP', 'MF', 'MQ', 'RE', 'YT', 'GB', 'GG', 'GI', 'IM', 'JE', 'CH', 'AD', 'MC', 'SM', 'VA', 'AL', 'BA', 'ME', 'MK', 'RS', 'MD', 'UA', 'TR', 'GE',
        'BR', 'CA', 'IN', 'CN', 'KR', 'TH', 'VN', 'ID', 'MY', 'ZA', 'NG', 'KE', 'EG', 'SA', 'AE', 'QA', 'BH', 'OM', 'IL', 'AR', 'CO', 'EC', 'PE', 'UY',
    ];

    private const ROUTES = [
        'home', 'join', 'join.organization', 'pages.*', 'topics.index', 'topics.show', 'tools', 'news.show', 'blog.index', 'blog.show',
        'directory.universities', 'directory.colleges', 'directory.organizations', 'directory.research-organizations', 'directory.journals', 'directory.publishers',
    ];

    /** Set on the request once the page really contains the script, so that its security header allows it. */
    public const LOADED = 'analytics.loaded';

    public function container(): string
    {
        return (string) settings('seo.gtm_id');
    }

    /** "yes", "no", or null while the visitor has not decided. */
    public function choice(Request $request): ?string
    {
        $choice = $request->cookie(self::COOKIE);

        return in_array($choice, ['yes', 'no'], true) ? $choice : null;
    }

    /**
     * The choice, or what applies without one: "no" when the browser sends Global Privacy
     * Control, null where we must ask first, and "yes" elsewhere.
     */
    public function answer(Request $request): ?string
    {
        return $this->choice($request) ?? match (true) {
            $request->header('Sec-GPC') === '1' => 'no',
            $this->needsConsent($request) => null,
            default => 'yes',
        };
    }

    /** By Cloudflare's guess of the country, which is not stored. Unknown (XX), Tor (T1) and no guess count as needed. */
    private function needsConsent(Request $request): bool
    {
        $country = strtoupper((string) $request->header('CF-IPCountry'));

        return preg_match('/^[A-Z]{2}$/', $country) !== 1 || $country === 'XX' || in_array($country, self::CONSENT_FIRST, true);
    }

    public function asks(Request $request): bool
    {
        return $this->answer($request) === null && $this->concerns($request);
    }

    public function loads(Request $request): bool
    {
        return $this->answer($request) === 'yes' && $this->concerns($request);
    }

    private function concerns(Request $request): bool
    {
        // Anything after "?" could be a code or a search text. Only campaign names
        // and the switch of Google's own test tool (Tag Assistant) are harmless.
        $unknown = array_filter(array_keys($request->query()), fn ($key) => ! str_starts_with((string) $key, 'utm_') && $key !== 'gtm_debug');

        return $this->container() !== '' && $request->routeIs(...self::ROUTES) && $unknown === [] && ! $this->isStaffBrowser($request);
    }

    private function isStaffBrowser(Request $request): bool
    {
        return $request->cookie(self::STAFF_COOKIE) !== null || $request->user()?->isStaff() === true;
    }

    /** @return array<int, Cookie> what removes Google's cookies, which can belong to this host or a parent domain */
    public function forget(Request $request): array
    {
        $labels = explode('.', $request->getHost());
        $domains = [null];
        while (count($labels) >= 2) {
            $domains[] = '.'.implode('.', $labels);
            array_shift($labels);
        }

        $cookies = [];
        foreach (array_keys($request->cookies->all()) as $name) {
            if (preg_match('/^_ga(_[A-Z0-9]+)?$/', (string) $name)) {
                foreach ($domains as $domain) {
                    $cookies[] = Cookie::create((string) $name, null, 1, '/', $domain, $request->isSecure(), false);
                }
            }
        }

        return $cookies;
    }
}
