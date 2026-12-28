<?php

namespace Modules\Networking\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Privacy: who may ask to connect, and the members this member blocked. */
class PrivacySettingsController
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('App/Settings/Privacy', [
            'preferences' => ['accepts_connection_requests' => $request->user()->preferences->accepts_connection_requests],
            'blocked' => DB::table('blocks')->join('users', 'users.id', '=', 'blocks.blocked_id')
                ->join('individual_profiles', 'individual_profiles.user_id', '=', 'users.id')
                ->where('blocks.blocker_id', $request->user()->id)
                ->orderByDesc('blocks.created_at')->orderBy('individual_profiles.display_name')
                ->get(['users.ulid', 'individual_profiles.username', 'individual_profiles.display_name', 'blocks.created_at'])
                ->map(fn ($b) => ['id' => $b->ulid, 'username' => $b->username, 'name' => $b->display_name, 'since' => Carbon::parse($b->created_at)->toFormattedDateString()]),
        ]);
    }
}
