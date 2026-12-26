<?php

namespace Modules\Networking\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Models\User;
use Modules\Networking\Services\Blocks;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Profiles\Support\ViewerContext;

class BlockController
{
    public function __construct(private readonly Blocks $blocks, private readonly ProfileVisibility $visibility) {}

    public function index(Request $request): Response
    {
        return Inertia::render('App/Network/Blocked', [
            'blocked' => DB::table('blocks')->join('users', 'users.id', '=', 'blocks.blocked_id')
                ->join('individual_profiles', 'individual_profiles.user_id', '=', 'users.id')
                ->where('blocks.blocker_id', $request->user()->id)
                ->orderByDesc('blocks.created_at')->orderBy('individual_profiles.display_name')
                ->get(['users.ulid', 'individual_profiles.username', 'individual_profiles.display_name', 'blocks.created_at'])
                ->map(fn ($b) => ['id' => $b->ulid, 'username' => $b->username, 'name' => $b->display_name, 'since' => Carbon::parse($b->created_at)->toFormattedDateString()]),
        ]);
    }

    public function confirm(Request $request, string $username): Response|RedirectResponse
    {
        $profile = $this->profile($username);
        if ($this->blocks->has($request->user()->id, $profile->user_id)) {
            return redirect()->route('app.network.blocked');
        }
        $this->mustSee($request, $profile);

        return Inertia::render('App/Network/Block', ['name' => $profile->display_name, 'username' => $profile->username]);
    }

    public function store(Request $request, string $username): RedirectResponse
    {
        $profile = $this->profile($username);
        if (! $this->blocks->has($request->user()->id, $profile->user_id)) {
            $this->mustSee($request, $profile);
            $this->blocks->block($request->user()->id, $profile->user_id);
        }

        return redirect()->route('app.network.blocked')->with('success', "You blocked {$profile->display_name}.");
    }

    public function destroy(Request $request, string $ulid): RedirectResponse
    {
        $user = User::query()->withTrashed()->where('ulid', $ulid)->first();
        // The same answer whether or not the account exists.
        abort_unless($user !== null && $this->blocks->has($request->user()->id, $user->id), 404);
        $this->blocks->unblock($request->user()->id, $user->id);

        return redirect()->route('app.network.blocked')->with('success', 'Unblocked. You can see each other again.');
    }

    private function profile(string $username): IndividualProfile
    {
        return IndividualProfile::query()->with('user')->where('username', $username)->firstOrFail();
    }

    /** Nobody learns here that a hidden profile exists, or that its owner blocked them. */
    private function mustSee(Request $request, IndividualProfile $profile): void
    {
        $viewer = ViewerContext::for($request->user(), $profile);
        abort_if($viewer->isOwner || ! $this->visibility->canViewProfile($viewer, $profile), 404);
    }
}
