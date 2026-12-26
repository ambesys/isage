<?php

namespace Modules\Networking\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Models\User;
use Modules\Networking\Services\Follows;
use Modules\Organizations\Models\Organization;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Profiles\Support\ViewerContext;

class FollowController
{
    private const PER_PAGE = 20;

    public function __construct(private readonly Follows $follows, private readonly ProfileVisibility $visibility) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('App/Network/Following', [
            'members' => $this->people($user, 'follower_id', 'user_id', 'members'),
            'followers' => $this->people($user, 'user_id', 'follower_id', 'followers'),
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

    /**
     * Profiles that this member may not see any more stay in the list without a name, so they can be removed.
     *
     * @return LengthAwarePaginator<int, array{id: string, name: string|null, detail: string|null, url: string|null}>
     */
    private function people(User $user, string $mine, string $theirs, string $page): LengthAwarePaginator
    {
        $rows = DB::table('follows')->where($mine, $user->id)->whereNotNull('user_id')->orderByDesc('id')->paginate(self::PER_PAGE, [$theirs.' as id'], $page)->withQueryString();
        $profiles = IndividualProfile::query()->with('user')->whereIn('user_id', collect($rows->items())->pluck('id'))->get()->keyBy('user_id');

        return $rows->through(function (object $row) use ($profiles, $user): array {
            $profile = $profiles->get($row->id);
            $sees = $profile !== null && $this->visibility->canViewProfile(ViewerContext::for($user, $profile), $profile);

            return [
                'id' => (string) $profile?->user->ulid,
                'name' => $sees ? $profile->display_name : null,
                'detail' => $sees ? $profile->headline : null,
                'url' => $sees ? $profile->publicUrl() : null,
            ];
        });
    }
}
