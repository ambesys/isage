<?php

namespace Modules\Platform\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The site's menus, in one place for the Blade pages (header, tab-bar) and the member area (TopBar.vue).
 * Links to directories that are closed, or pages that do not exist yet, are left out.
 * "View profile" is added by both bars, because the address belongs to the Profiles module.
 * docs/design/MEMBER_AREA_UX.md section 3.
 */
class Navigation
{
    /** The menu goes to the first open one and has its name, so that the menu and the page always match. */
    public const ORGANIZATIONS = [
        '/institutions' => 'All institutions', '/universities' => 'Universities', '/colleges' => 'Colleges',
        '/research-organizations' => 'Research organizations', '/journals' => 'Journals', '/publishers' => 'Publishers',
    ];

    /**
     * @return array{
     *     home: array{label: string, href: string, active: bool},
     *     about: list<array{label: string, href: string, active: bool}>,
     *     directory: list<list<array{label: string, href: string, active: bool}>>,
     *     directoryActive: bool,
     *     organizations: array{label: string, href: string, active: bool}|null,
     *     alertsActive: bool,
     *     me: list<list<array{label: string, href: string, active: bool}>>,
     *     meActive: bool,
     *     initials: string,
     * }
     */
    public function for(Request $request): array
    {
        $user = $request->user();
        $item = fn (string $label, string $href): array => ['label' => $label, 'href' => $href, 'active' => $this->isAt($request, $href)];
        /** @param array<string, string> $links */
        $open = fn (array $links): array => collect($links)->filter(fn (string $href) => page_exists($href))->map(fn (string $href, string $label) => $item($label, $href))->values()->all();

        $directory = array_values(array_filter([
            $open(['Researchers' => '/researchers', 'Educators' => '/educators', ...($user ? ['Reviewers and experts' => '/experts'] : [])]),
            $open(['Publications' => '/publications', 'Topics' => '/topics', 'Collaborations' => '/collaborations']),
            // Appear by themselves when they are built.
            $open(['Research groups' => '/research-groups', 'Discussions' => '/discussions', 'Questions' => '/questions', 'Opportunities' => '/opportunities', 'Events' => '/events']),
        ]));
        $organizations = array_values(array_filter(array_keys(self::ORGANIZATIONS), page_exists(...)));

        $me = $user ? [
            [
                ['active' => $request->is('app/profile/*')] + $item('Edit profile', '/app/profile/basics'),
                $item('Membership & certificates', '/app/membership'),
                $item('My network', '/app/network'),
                ['active' => $request->is('app/organizations*', 'app/org/*')] + $item('My organizations', '/app/organizations'),
            ],
            [
                ['active' => $request->is('app/settings/*')] + $item('Settings', '/app/settings/privacy'),
                $item('Help', '/help'),
                ...($user->can('admin.access') ? [$item('Staff area', '/admin')] : []),
            ],
        ] : [];

        return [
            'home' => $user ? $item('Dashboard', '/app') : $item('Home', '/'),
            // The same for everybody: signing in adds things on the right and never takes a public page away.
            'about' => [$item('Membership', '/membership'), $item('About', '/about')],
            'directory' => $directory,
            'directoryActive' => collect($directory)->flatten(1)->contains('active', true),
            'organizations' => $organizations ? ['active' => collect($organizations)->contains(fn (string $href) => $this->isAt($request, $href)) || $request->is('organization/*')] + $item($organizations[0] === '/institutions' ? 'Institutions' : self::ORGANIZATIONS[$organizations[0]], $organizations[0]) : null,
            'alertsActive' => $request->is('app/notifications'),
            'me' => $me,
            // Every member page belongs to "Me", except the dashboard and the notifications.
            'meActive' => $user && $request->is('app/*', 'admin', 'admin/*') && ! $request->is('app/notifications'),
            'initials' => $user ? $this->initials((string) $user->name) : '',
        ];
    }

    private function isAt(Request $request, string $href): bool
    {
        $path = ltrim((string) parse_url($href, PHP_URL_PATH), '/');

        return match ($path) {
            '' => $request->is('/'),
            'app' => $request->is('app'),
            default => $request->is($path, $path.'/*'),
        };
    }

    private function initials(string $name): string
    {
        $letters = Str::of($name)->explode(' ')->filter()->map(fn ($word) => mb_substr((string) $word, 0, 1))->values();

        return mb_strtoupper($letters->first().($letters->count() > 1 ? $letters->last() : ''));
    }
}
