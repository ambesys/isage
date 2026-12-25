<?php

namespace Modules\Platform\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Static informational and policy pages (server-rendered).
 * Policy texts are drafts pending legal review and say so on the page.
 */
class PageController
{
    public const PAGES = [
        'about' => ['title' => 'About', 'description' => 'About this independent international academic network: mission, independence and governance.'],
        'membership' => ['title' => 'Membership', 'description' => 'Free academic membership: who can join, what is included and what membership does and does not mean.'],
        'verification-policy' => ['title' => 'How we verify', 'description' => 'How verification works: claim-specific, evidence-based and transparent.'],
        'privacy' => ['title' => 'Privacy policy', 'description' => 'How member data is collected, used, protected and controlled.', 'draft' => true],
        'terms' => ['title' => 'Terms of service', 'description' => 'The terms that apply to using the network.', 'draft' => true],
        'community-guidelines' => ['title' => 'Community guidelines', 'description' => 'Standards of conduct for members and organizations.', 'draft' => true],
        'credits' => ['title' => 'Data sources & credits', 'description' => 'Where the public data, images and icons on this site come from, and their licences.'],
    ];

    public function show(Request $request): View
    {
        $page = $request->route()->defaults['page'];

        return view('platform::pages.'.$page, ['page' => self::PAGES[$page] + ['slug' => $page]]);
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
