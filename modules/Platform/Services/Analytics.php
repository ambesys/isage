<?php

namespace Modules\Platform\Services;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Google Tag Manager, only after the visitor said yes and only on general pages.
 *
 * Pages with personal data or codes in them or in their address never load it:
 * profiles, verification, search, forms for accounts and messages, and everything
 * behind the sign-in (/app and /admin). Members are counted on general pages like any
 * other visitor who said yes, and nothing tells Google who they are.
 */
class Analytics
{
    public const COOKIE = 'cookie_choice';

    /** Half a year. Then we ask again. */
    public const CHOICE_MINUTES = 60 * 24 * 180;

    private const ROUTES = [
        'home', 'join', 'join.organization', 'pages.*', 'topics.index', 'topics.show', 'tools',
        'directory.universities', 'directory.colleges', 'directory.institutions', 'directory.research-organizations', 'directory.journals', 'directory.publishers',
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

    public function asks(Request $request): bool
    {
        return $this->choice($request) === null && $this->concerns($request);
    }

    public function loads(Request $request): bool
    {
        return $this->choice($request) === 'yes' && $this->concerns($request);
    }

    private function concerns(Request $request): bool
    {
        // Anything after "?" could be a code or a search text. Only campaign names
        // and the switch of Google's own test tool (Tag Assistant) are harmless.
        $unknown = array_filter(array_keys($request->query()), fn ($key) => ! str_starts_with((string) $key, 'utm_') && $key !== 'gtm_debug');

        return $this->container() !== '' && $request->routeIs(...self::ROUTES) && $unknown === [];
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
