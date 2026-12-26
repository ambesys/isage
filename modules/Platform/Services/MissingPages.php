<?php

namespace Modules\Platform\Services;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Platform\Models\MissingPage;
use Modules\Platform\Models\Redirect;

/**
 * What happens when an address has no page: a redirect that staff made, or a
 * note for staff. Only addresses that something links to are noted, so that
 * scanners looking for weak spots do not fill the list.
 */
class MissingPages
{
    /**
     * Never redirected and never noted. A missing profile can be a private one,
     * and some of the others carry IDs or secrets.
     */
    public const CLOSED = ['admin', 'app', 'api', 'profile', 'verify', 'reset-password', 'email', 'storage', 'build'];

    public const KEEP_DAYS = 90;

    private const MOST = 1000;

    private const SEARCH_ENGINES = '/Googlebot|bingbot|DuckDuckBot|YandexBot|Baiduspider|Applebot/';

    public function answer(Request $request): ?RedirectResponse
    {
        $path = '/'.ltrim($request->path(), '/');
        if (! $request->isMethod('GET') || $request->expectsJson() || self::isClosed($path) || ! self::isPath($path)) {
            return null;
        }

        $redirect = Redirect::query()->where('from_path', $path)->first();
        if ($redirect !== null) {
            Redirect::query()->whereKey($redirect->id)->toBase()->increment('hits');

            return redirect($redirect->to_path, 301);
        }
        $this->note($request, $path);

        return null;
    }

    public static function isClosed(string $path): bool
    {
        return in_array(strtolower(explode('/', $path)[1] ?? ''), self::CLOSED, true);
    }

    /** A plain address on this site: never "//other.example". */
    public static function isPath(string $path): bool
    {
        return mb_strlen($path) <= 191 && preg_match('~^/(?:[A-Za-z0-9._\~%-]+(?:/[A-Za-z0-9._\~%-]+)*)?$~D', $path) === 1;
    }

    private function note(Request $request, string $path): void
    {
        $from = parse_url((string) $request->headers->get('referer'));
        $host = is_array($from) ? strtolower($from['host'] ?? '') : '';
        $column = match (true) {
            $host !== '' && $host === strtolower($request->getHost()) => 'from_own_pages',
            $host !== '' => 'from_other_sites',
            preg_match(self::SEARCH_ENGINES, (string) $request->userAgent()) === 1 => 'from_search_engines',
            default => null,
        };
        if ($column === null) {
            return;
        }

        $page = MissingPage::query()->where('path', $path)->first();
        if ($page === null) {
            if (MissingPage::query()->count() >= self::MOST) {
                return;
            }
            $page = MissingPage::query()->createOrFirst(['path' => $path]);
        }
        $on = $column === 'from_own_pages' ? ($from['path'] ?? '/') : null;
        MissingPage::query()->whereKey($page->id)->toBase()->increment($column, 1, ['last_seen_at' => now()]
            + ($on !== null && self::isPath($on) && ! self::isClosed($on) ? ['linked_on' => $on] : []));
    }
}
