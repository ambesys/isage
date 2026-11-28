<?php

namespace Modules\Profiles\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfileCompleteness;

class DashboardController
{
    public function __invoke(Request $request, ProfileCompleteness $completeness): Response
    {
        $user = $request->user();
        $profile = IndividualProfile::query()->where('user_id', $user->id)->firstOrFail();
        $score = $completeness->refresh($profile);

        return Inertia::render('App/Dashboard', [
            'name' => $profile->given_name,
            'score' => $score,
            'checklist' => $completeness->checklist($profile),
            'publicUrl' => $profile->publicUrl(),
            'profileVisibility' => $profile->visibility->value,
            'twoFactorEnabled' => $user->hasConfirmedTwoFactor(),
            'isStaff' => $user->can('admin.access'),
            'accountActive' => $user->isActive(),
        ]);
    }
}
