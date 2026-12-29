<?php

namespace Modules\Profiles\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfileCompleteness;
use Modules\Profiles\Services\ProfilePresenter;
use Modules\Profiles\Services\ProfileViews;
use Modules\Profiles\Support\ViewerContext;
use Modules\Shared\Contracts\MemberPass;
use Modules\Shared\Contracts\PersonalInvitation;

class DashboardController
{
    public function __invoke(Request $request, ProfileCompleteness $completeness, ProfilePresenter $presenter, ProfileViews $views, MemberPass $pass, PersonalInvitation $invitation): Response|RedirectResponse
    {
        $user = $request->user();
        $profile = IndividualProfile::query()->where('user_id', $user->id)->firstOrFail();
        if ($profile->setup_pending) {
            $profile->forceFill(['setup_pending' => false])->saveQuietly();

            return redirect('/app/profile/setup');
        }
        $score = $completeness->refresh($profile);

        // The owner's own view, so private sections count too.
        $page = $presenter->present($profile, ViewerContext::for($user, $profile));
        /** @var array<int, array<string, mixed>> $sections */
        $sections = $page['sections'];
        $items = collect($sections)->whereIn('key', ProfilePresenter::VERIFIABLE_SECTIONS)->pluck('items')->collapse();

        return Inertia::render('App/Dashboard', [
            'name' => $profile->given_name,
            'pass' => $pass->for($user->id),
            'invitation' => $user->isActive() && $user->hasVerifiedEmail() ? $invitation->for($user->id) : null,
            'card' => [
                'headline' => $profile->headline ?? $page['primary_role'],
                'email_confirmed' => $user->hasVerifiedEmail(),
                'badges' => $items->pluck('badges')->collapse()->values(),
            ],
            'unverifiedItem' => $items->firstWhere('self_reported', true)['title'] ?? null,
            'activity' => $user->notifications()->limit(5)->get()->map(fn (DatabaseNotification $n) => [
                'id' => $n->id,
                'title' => $n->data['title'] ?? '',
                'body' => $n->data['body'] ?? '',
                'at' => Carbon::parse($n->getAttribute('created_at'))->diffForHumans(),
            ]),
            'views' => $views->recent($user->id),
            'score' => $score,
            'checklist' => $completeness->checklist($profile),
            'publicUrl' => $profile->publicUrl(),
            'profileVisibility' => $profile->visibility->value,
            'profileHidden' => $profile->hidden_at !== null,
            'twoFactorEnabled' => $user->hasConfirmedTwoFactor(),
            'isStaff' => $user->can('admin.access'),
            'accountActive' => $user->isActive(),
        ]);
    }
}
