<?php

namespace Modules\Moderation\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Moderation\Actions\ReportMember;
use Modules\Moderation\Contracts\ReportablePosts;
use Modules\Moderation\Support\Reasons;
use Modules\Profiles\Contracts\BlockChecker;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Profiles\Support\ViewerContext;

/** Only for members who can open the profile, or who blocked it themselves. */
class ReportController
{
    public function __construct(private readonly ProfileVisibility $visibility, private readonly BlockChecker $blocks, private readonly ReportablePosts $posts) {}

    public function create(Request $request, string $username): Response
    {
        [$profile, $viewer] = $this->reportable($request, $username);

        return Inertia::render('App/Report', [
            'name' => $profile->display_name,
            'username' => $profile->username,
            'reasons' => Reasons::options(),
            'blocked' => $viewer->isBlocked,
            'post' => $this->post($request, $profile),
        ]);
    }

    public function store(Request $request, string $username, ReportMember $report): RedirectResponse
    {
        [$profile, $viewer] = $this->reportable($request, $username);
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(Reasons::LABELS))],
            'details' => ['required', 'string', 'min:10', 'max:2000'],
        ], ['reason.required' => 'Choose a reason.']);
        $report->handle($request->user(), $profile, new ViewerContext(false, $viewer->isMember, $viewer->isConnection), $data['reason'], $data['details'], $this->post($request, $profile));

        return redirect('/app')->with('success', 'Thank you. Our staff will look at it and tell you when they are done.');
    }

    /** @return array{kind: string, title: string, text: string, url: string, id: string}|null */
    private function post(Request $request, IndividualProfile $profile): ?array
    {
        $id = $request->input('post');
        if ($id === null) {
            return null;
        }
        $post = is_string($id) ? $this->posts->find($id, $profile->user_id, $request->user()) : null;
        abort_if($post === null, 404);

        return $post + ['id' => $id];
    }

    /** @return array{IndividualProfile, ViewerContext} */
    private function reportable(Request $request, string $username): array
    {
        $profile = IndividualProfile::query()->with('user')->where('username', $username)->firstOrFail();
        $viewer = ViewerContext::for($request->user(), $profile);
        // Someone who was blocked gets the same answer as for a profile that does not exist.
        $mine = ! $viewer->isBlocked || $this->blocks->has($request->user()->id, $profile->user_id);
        $sees = $this->visibility->canViewProfile(new ViewerContext(false, $viewer->isMember, $viewer->isConnection), $profile);
        abort_if($viewer->isOwner || ! $mine || ! $sees, 404);

        return [$profile, $viewer];
    }
}
