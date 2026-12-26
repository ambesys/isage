<?php

namespace Modules\Networking\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Models\User;
use Modules\Networking\Services\Follows;
use Modules\Networking\Services\MemberRows;
use Modules\Organizations\Models\Organization;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Profiles\Support\ViewerContext;

class FollowController
{
    private const PER_PAGE = 20;

    public function __construct(private readonly Follows $follows, private readonly ProfileVisibility $visibility) {}

    public function index(Request $request, MemberRows $rows): Response
    {
        $user = $request->user();

        return Inertia::render('App/Network/Following', [
            'members' => $rows->page($user, $this->follows->ofMembers('follower_id', $user->id)->select('user_id as id'), 'members'),
            'followers' => $rows->page($user, $this->follows->ofMembers('user_id', $user->id)->select('follower_id as id'), 'followers'),
            'organizations' => Organization::query()->with('type')->join('follows', 'follows.organization_id', '=', 'organizations.id')
                ->where('follows.follower_id', $user->id)->orderByDesc('follows.id')->select('organizations.*')
                ->paginate(self::PER_PAGE, pageName: 'organizations')->withQueryString()
                ->through(fn (Organization $o) => $o->isPublic()
                    ? ['id' => $o->ulid, 'name' => $o->official_name, 'detail' => $o->type->name, 'url' => route('organizations.show', $o->slug)]
                    : ['id' => $o->ulid, 'name' => null, 'detail' => null, 'url' => null]),
        ]);
    }

    public function followMember(Request $request, string $username): RedirectResponse
    {
        $profile = IndividualProfile::query()->with('user')->where('username', $username)->firstOrFail();
        $viewer = ViewerContext::for($request->user(), $profile);
        abort_if($viewer->isOwner || ! $this->visibility->canViewProfile($viewer, $profile), 404);
        $this->follows->followMember($request->user(), $profile);

        return back(fallback: $profile->publicUrl());
    }

    /** Also for a profile the member can no longer see. The answer is the same whether or not it exists. */
    public function unfollowMember(Request $request, string $ulid): RedirectResponse
    {
        $id = User::query()->withTrashed()->where('ulid', $ulid)->value('id');
        if ($id !== null) {
            $this->follows->unfollow($request->user()->id, Follows::MEMBER, $id);
        }

        return back(fallback: route('app.network.following'));
    }

    public function followOrganization(Request $request, string $slug): RedirectResponse
    {
        $organization = Organization::query()->public()->where('slug', $slug)->firstOrFail();
        $this->follows->followOrganization($request->user(), $organization);

        return back(fallback: route('organizations.show', $organization->slug));
    }

    public function unfollowOrganization(Request $request, string $ulid): RedirectResponse
    {
        $id = Organization::query()->where('ulid', $ulid)->value('id');
        if ($id !== null) {
            $this->follows->unfollow($request->user()->id, Follows::ORGANIZATION, $id);
        }

        return back(fallback: route('app.network.following'));
    }
}
