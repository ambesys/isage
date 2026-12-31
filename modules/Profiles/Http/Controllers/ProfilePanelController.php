<?php

namespace Modules\Profiles\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Platform\Http\Middleware\SecurityHeaders;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\BasicsForm;
use Modules\Profiles\Services\ProfileEditor;
use Modules\Profiles\Support\ProfileSections;
use Symfony\Component\Intl\Countries;

/** The form of one part of the profile, in a frame over the member's own profile page. */
class ProfilePanelController
{
    public function __invoke(Request $request, string $section, BasicsForm $basics, ProfileEditor $editor): Response
    {
        $request->attributes->set(SecurityHeaders::OWN_FRAME, true);
        $profile = IndividualProfile::query()->with(['photo', 'sectionVisibility'])->where('user_id', $request->user()->id)->firstOrFail();

        return Inertia::render('App/Profile/Panel', ['part' => $section] + (ProfileSections::isItemSection($section)
            ? ['section' => $editor->sections($profile, [$section])[0], 'countries' => Countries::getNames()]
            : $basics->props($request, $profile)));
    }
}
