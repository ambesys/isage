<?php

namespace Modules\Profiles\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Platform\Services\Slugs;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Seo\ProfileSeo;
use Modules\Profiles\Services\ProfilePresenter;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Profiles\Support\ViewerContext;

/**
 * Public profile page: /profile/{username} (Blade, server-rendered).
 */
class ProfilePageController
{
    public function show(Request $request, string $username, Slugs $slugs, ProfileVisibility $visibility, ProfilePresenter $presenter, ProfileSeo $seo): View|RedirectResponse
    {
        $profile = IndividualProfile::query()->with('user.preferences')->where('username', $username)->first();

        if (! $profile) {
            $previousId = $slugs->resolveOld((new IndividualProfile)->getMorphClass(), $username);
            $moved = $previousId ? IndividualProfile::query()->find($previousId) : null;
            abort_unless($moved !== null, 404);

            return redirect()->route('profiles.show', $moved->username, 301);
        }

        $viewer = ViewerContext::for($request->user(), $profile);

        // Private, members-only (for guests), suspended or unverified: 404 so existence is not revealed.
        abort_unless($visibility->canViewProfile($viewer, $profile), 404);

        $data = $presenter->present($profile, $viewer);

        return view('profiles::show', $data + [
            'seo' => $seo->describe($profile),
            'robots' => $seo->indexable($profile) ? null : 'noindex,follow',
        ]);
    }
}
