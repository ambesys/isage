<?php

namespace Modules\Profiles\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Modules\Organizations\Models\OrganizationMember;
use Modules\Platform\Services\Slugs;
use Modules\Profiles\Contracts\RelatedProfiles;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\ProfileContact;
use Modules\Profiles\Seo\ProfileSeo;
use Modules\Profiles\Services\ProfileCompleteness;
use Modules\Profiles\Services\ProfilePresenter;
use Modules\Profiles\Services\ProfileViews;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Profiles\Support\ProfileSections;
use Modules\Profiles\Support\ViewerContext;
use Modules\Shared\Contracts\MemberPass;

/**
 * Public profile page: /profile/{username} (Blade, server-rendered).
 */
class ProfilePageController
{
    public function show(Request $request, string $username, Slugs $slugs, ProfileVisibility $visibility, ProfilePresenter $presenter, ProfileSeo $seo, ProfileViews $views, RelatedProfiles $related, ProfileCompleteness $completeness, MemberPass $pass): View|RedirectResponse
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
        $views->record($request, $profile, $viewer);

        return view('profiles::show', $data + [
            'seo' => $seo->describe($profile),
            'robots' => $seo->indexable($profile) ? null : 'noindex,follow',
            'related' => $related->for($profile, $request->user()),
            'mine' => $viewer->isOwner ? [
                'score' => $completeness->refresh($profile),
                'missing' => array_slice(array_values(array_filter($completeness->checklist($profile), fn (array $item) => ! $item['done'])), 0, 3),
                'views' => $views->recent($profile->user_id),
                'manages' => OrganizationMember::query()->where('user_id', $profile->user_id)->exists(),
                'pass' => $pass->for($profile->user_id),
                'contact' => ProfileContact::query()->where('user_id', $profile->user_id)->exists(),
                'open' => $this->asked($request),
                'empty' => array_filter(ProfileSections::SECTIONS, fn (string $key) => ProfileSections::isShown($key) && ! in_array($key, array_column($data['sections'], 'key'), true), ARRAY_FILTER_USE_KEY),
            ] : null,
        ]);
    }

    /** /app/profile/edit/… leads here: the address of the popup to open at once. */
    private function asked(Request $request): ?string
    {
        $part = $request->query('edit');

        return in_array($part, ProfileSections::panels(), true)
            ? route('app.profile.panel', ['section' => $part] + array_filter(Arr::only($request->query(), ['add', 'organization', 'ror']), is_string(...)))
            : null;
    }
}
