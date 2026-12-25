<?php

namespace Modules\Organizations\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Modules\Organizations\Models\Organization;
use Modules\Platform\Services\Slugs;

/**
 * Public organization profile (Blade, server-rendered).
 */
class OrganizationPageController
{
    public function show(string $slug, Slugs $slugs): View|RedirectResponse
    {
        $organization = Organization::query()->with(['type', 'logo', 'departments', 'parent'])->where('slug', $slug)->first();

        if (! $organization) {
            $previousId = $slugs->resolveOld((new Organization)->getMorphClass(), $slug);
            $moved = $previousId ? Organization::query()->find($previousId) : null;
            abort_unless($moved !== null, 404);

            return redirect()->route('organizations.show', $moved->slug, 301);
        }

        // Pending, rejected or suspended organizations are invisible to the public (404, not 403).
        abort_unless(Gate::allows('view', $organization) && $organization->isPublic(), 404);

        $claimed = $organization->isClaimed();

        return view('organizations::show', [
            'organization' => $organization,
            'claimed' => $claimed,
            'rorId' => $organization->rorId?->value,
            // Unclaimed pages are never indexed (D6). Null = the site-wide rule.
            'robots' => $claimed ? null : 'noindex,follow',
        ]);
    }
}
