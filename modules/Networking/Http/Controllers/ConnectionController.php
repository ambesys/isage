<?php

namespace Modules\Networking\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Models\User;
use Modules\Networking\Services\Connections;
use Modules\Networking\Services\MemberRows;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Profiles\Support\ViewerContext;

class ConnectionController
{
    public function __construct(private readonly Connections $connections, private readonly ProfileVisibility $visibility) {}

    public function index(Request $request, MemberRows $rows): Response
    {
        $user = $request->user();

        return Inertia::render('App/Network/Connections', [
            'received' => $rows->page($user, $this->connections->received($user->id)->orderByDesc('asked_at')->orderByDesc('id')->select('requester_id as id', 'reason', 'asked_at as at'), 'received'),
            'sent' => $rows->page($user, $this->connections->sent($user->id)->orderByDesc('asked_at')->orderByDesc('id')->select('recipient_id as id', 'reason', 'asked_at as at'), 'sent'),
            'connections' => $rows->page($user, DB::query()->fromSub(
                DB::table('connections')->where('user_low_id', $user->id)->select('user_high_id as id', 'connected_at as at')
                    ->unionAll(DB::table('connections')->where('user_high_id', $user->id)->select('user_low_id as id', 'connected_at as at')), 'c')
                ->orderByDesc('at')->orderByDesc('id'), 'connections'),
            'waitDays' => Connections::WAIT_DAYS,
        ]);
    }

    public function create(Request $request, string $username): Response|RedirectResponse
    {
        $profile = $this->visibleProfile($request, $username);
        $state = $this->connections->state($request->user()->id, $profile->user_id);
        if (in_array($state, ['connected', 'answer', 'waiting'], true)) {
            return redirect()->route('app.network.connections');
        }

        return Inertia::render('App/Network/Connect', [
            'name' => $profile->display_name,
            'username' => $profile->username,
            'reasons' => Connections::REASONS,
            'obstacle' => $state === 'closed' ? $profile->display_name.' does not take connection requests.' : $this->connections->obstacle($request->user(), $profile),
        ]);
    }

    public function store(Request $request, string $username): RedirectResponse
    {
        $profile = $this->visibleProfile($request, $username);
        $data = $request->validate(['reason' => ['required', 'string', Rule::in(array_keys(Connections::REASONS))]], ['reason.required' => 'Choose a reason.']);
        $connected = $this->connections->ask($request->user(), $profile, $data['reason']);

        return redirect()->route('app.network.connections')->with('success', $connected ? "You and {$profile->display_name} are connected." : "We asked {$profile->display_name}.");
    }

    public function accept(Request $request, string $ulid): RedirectResponse
    {
        $requester = $this->member($ulid);
        $profile = IndividualProfile::query()->with('user')->where('user_id', $requester->id)->firstOrFail();
        // Only someone whose profile they can see. Otherwise they would not know whom they accept.
        $ok = $this->visibility->canViewProfile(ViewerContext::for($request->user(), $profile), $profile) && $this->connections->accept($request->user(), $requester);

        return back(fallback: route('app.network.connections'))->with(...$ok ? ['success', "You and {$profile->display_name} are connected."] : ['error', 'This request is no longer open.']);
    }

    public function decline(Request $request, string $ulid): RedirectResponse
    {
        $this->connections->decline($request->user()->id, $this->member($ulid)->id);

        return back(fallback: route('app.network.connections'))->with('success', 'Declined. We do not tell them.');
    }

    public function withdraw(Request $request, string $ulid): RedirectResponse
    {
        $this->connections->withdraw($request->user()->id, $this->member($ulid)->id);

        return back(fallback: route('app.network.connections'))->with('success', 'Request withdrawn.');
    }

    public function destroy(Request $request, string $ulid): RedirectResponse
    {
        $this->connections->remove($request->user()->id, $this->member($ulid)->id);

        return back(fallback: route('app.network.connections'))->with('success', 'Connection removed. We do not tell them.');
    }

    private function member(string $ulid): User
    {
        return User::query()->withTrashed()->where('ulid', $ulid)->firstOrFail();
    }

    private function visibleProfile(Request $request, string $username): IndividualProfile
    {
        $profile = IndividualProfile::query()->with('user')->where('username', $username)->firstOrFail();
        $viewer = ViewerContext::for($request->user(), $profile);
        abort_if($viewer->isOwner || ! $this->visibility->canViewProfile($viewer, $profile), 404);

        return $profile;
    }
}
