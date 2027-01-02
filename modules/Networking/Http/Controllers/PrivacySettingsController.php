<?php

namespace Modules\Networking\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfileVisibility;

/** Settings → Privacy: who sees and finds the member, who may ask to connect, and the members they blocked. */
class PrivacySettingsController
{
    public function __invoke(Request $request, ProfileVisibility $visibility): Response
    {
        $profile = IndividualProfile::query()->with('sectionVisibility')->where('user_id', $request->user()->id)->firstOrFail();

        return Inertia::render('App/Settings/Privacy', [
            'visibility' => $profile->visibility->value,
            'sections' => $visibility->choices($profile),
            'preferences' => $request->user()->preferences->only(['indexing_opt_in', 'show_in_directories', 'open_to_review', 'open_to_expert_requests', 'accepts_connection_requests', 'thank_publicly']),
            'blocked' => DB::table('blocks')->join('users', 'users.id', '=', 'blocks.blocked_id')
                ->join('individual_profiles', 'individual_profiles.user_id', '=', 'users.id')
                ->where('blocks.blocker_id', $request->user()->id)
                ->orderByDesc('blocks.created_at')->orderBy('individual_profiles.display_name')
                ->get(['users.ulid', 'individual_profiles.username', 'individual_profiles.display_name', 'blocks.created_at'])
                ->map(fn ($b) => ['id' => $b->ulid, 'username' => $b->username, 'name' => $b->display_name, 'since' => Carbon::parse($b->created_at)->toFormattedDateString()]),
        ]);
    }
}
