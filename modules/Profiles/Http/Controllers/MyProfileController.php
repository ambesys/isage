<?php

namespace Modules\Profiles\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Modules\Profiles\Models\IndividualProfile;
use Symfony\Component\HttpFoundation\Response;

/**
 * /app/profile/edit/{section}: a stable address for links in e-mails, help pages and other modules.
 * It opens the member's own profile with the popup of that part. Without a part, just the profile.
 */
class MyProfileController
{
    public function __invoke(Request $request, ?string $section = null): Response
    {
        $profile = IndividualProfile::query()->where('user_id', $request->user()->id)->firstOrFail();
        $query = $section === null ? [] : ['edit' => $section] + array_filter(Arr::only($request->query(), ['add', 'organization', 'ror']), is_string(...));

        // The profile is not an Inertia page, so links inside the member area need a full visit.
        return Inertia::location($profile->publicUrl().($query ? '?'.http_build_query($query) : ''));
    }
}
