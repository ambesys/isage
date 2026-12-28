<?php

namespace Modules\Platform\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Modules\Platform\Models\PageVersion;
use Modules\Platform\Pages\PageCatalog;
use Modules\Platform\Pages\PageRenderer;
use Modules\Platform\Pages\PageTexts;

/**
 * Informational and policy pages (server-rendered). Staff edit their texts in Admin → Pages.
 * Policy texts are drafts pending legal review and say so on the page.
 */
class PageController
{
    public const PAGES = [
        'about' => ['title' => 'About', 'description' => 'About this independent international academic network: mission, independence and governance.'],
        'membership' => ['title' => 'Membership', 'description' => 'Free academic membership: who can join, what is included and what membership does and does not mean.'],
        'verification-policy' => ['title' => 'How we verify', 'description' => 'How verification works: claim-specific, evidence-based and transparent.'],
        'independent-scholars' => ['title' => 'How independent scholars can verify', 'description' => 'How researchers without an institution can join and have publications, degrees and positions verified.'],
        'get-involved' => ['title' => 'Get involved', 'description' => 'Ways to take part in this academic network today, from reporting a mistake to setting up a page for your institution.'],
        'help' => ['title' => 'Help', 'description' => 'Answers about your account, profile, membership and verification, and how to reach us.'],
        'leadership' => ['title' => 'Leadership', 'description' => 'The people responsible for this network, and their roles.'],
        'conflict-of-interest' => ['title' => 'Conflict of interest policy', 'description' => 'How this network deals with the other interests of its owner and staff.', 'draft' => true],
        'accessibility' => ['title' => 'Accessibility', 'description' => 'What we do to make this site usable for everyone, known limits and how to report a problem.'],
        'privacy' => ['title' => 'Privacy policy', 'description' => 'How member data is collected, used, protected and controlled.', 'draft' => true],
        'terms' => ['title' => 'Terms of service', 'description' => 'The terms that apply to using the network.', 'draft' => true],
        'community-guidelines' => ['title' => 'Community guidelines', 'description' => 'Standards of conduct for members and organizations.', 'draft' => true],
        'credits' => ['title' => 'Data sources & credits', 'description' => 'Where the public data, images and icons on this site come from, and their licences.'],
    ];

    /** Pages that only announce their content until staff publish the real text. Search engines get them after that. */
    private const UNFINISHED = ['leadership'];

    public function __construct(private PageTexts $texts, private PageRenderer $renderer) {}

    public function show(Request $request): View
    {
        $page = $request->route()->defaults['page'];

        return isset(PageCatalog::PAGES[$page])
            ? $this->render($page, $this->texts->live($page))
            : view('platform::pages.'.$page, ['page' => self::PAGES[$page] + ['slug' => $page]]);
    }

    /** @return array<int, string> pages for the sitemap */
    public static function indexable(PageTexts $texts): array
    {
        return array_values(array_filter(array_keys(self::PAGES), fn (string $slug) => ! in_array($slug, self::UNFINISHED, true) || $texts->live($slug) !== null));
    }

    /** Also used for previews, so staff see exactly what visitors will see. */
    public function render(string $slug, ?PageVersion $version, ?string $preview = null): View
    {
        $content = $this->texts->content($slug, $version);
        $page = self::PAGES[$slug] + ['slug' => $slug, 'preview' => $preview, 'robots' => ! $version && in_array($slug, self::UNFINISHED, true) ? 'noindex,follow' : null];
        if ($version) {
            $page['draft'] = $version->legal_draft;
            $page['version'] = (PageCatalog::PAGES[$slug]['policy'] ?? false) && $version->published_at ? $version->label() : null;
        }

        return view('platform::pages.text', [
            'page' => $page,
            'facts' => array_map($this->renderer->line(...), array_values(array_filter(array_map('trim', explode("\n", $content['facts']))))),
            'html' => $this->renderer->html($content['body']),
        ]);
    }

    public function join(): View
    {
        return view('platform::join');
    }

    public function joinOrganization(): View
    {
        return view('platform::join-organization');
    }
}
