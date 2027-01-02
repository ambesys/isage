<?php

namespace Modules\Identity\Http\Controllers;

use App\Actions\Fortify\UpdateUserPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Events\PasswordChanged;
use Modules\Identity\Models\EmailChange;
use Modules\Identity\Models\UserConsent;
use Modules\Identity\Services\IdentityConfirmation;
use Modules\Identity\Services\SignInWays;
use Modules\Platform\Services\Audit;

class SettingsController
{
    public function account(Request $request, SignInWays $ways, IdentityConfirmation $confirmation): Response
    {
        $user = $request->user();

        return Inertia::render('App/Settings/Account', [
            'email' => $user->email,
            'emailChange' => EmailChange::query()->where('user_id', $user->id)->waiting()->latest('id')->first()?->only(['new_email']),
            'twoFactor' => [
                'enabled' => $user->two_factor_secret !== null,
                'confirmed' => $user->hasConfirmedTwoFactor(),
                'required' => $user->can('admin.access'),
            ],
            'identity' => ['has_password' => $user->has_password, 'confirmed' => $confirmation->isRecent($request)],
            'methods' => $ways->all($user),
            'status' => session('status'),
            'csrf' => csrf_token(),
        ]);
    }

    /** Members without a password come here to confirm that it is them. The middleware does that, then they return to the page. */
    public function confirmed(string $page): RedirectResponse
    {
        return redirect()->route($page === 'data' ? 'app.settings.data' : 'app.settings.account');
    }

    public function updatePassword(Request $request, UpdateUserPassword $updater, Audit $audit): RedirectResponse
    {
        $user = $request->user();
        $first = ! $user->has_password;
        $updater->update($user, $request->only('current_password', 'password', 'password_confirmation'));
        $audit->record($first ? 'user.password_set' : 'user.password_changed', $user);
        PasswordChanged::dispatch($user);

        return back()->with('success', $first ? 'Your password is set. You can now also sign in with your e-mail address and password.' : 'Password updated.');
    }

    /** From Settings → Privacy. Choices that are not sent stay as they are. */
    public function updatePrivacy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'indexing_opt_in' => ['sometimes', 'boolean'],
            'show_in_directories' => ['sometimes', 'boolean'],
            'open_to_review' => ['sometimes', 'boolean'],
            'open_to_expert_requests' => ['sometimes', 'boolean'],
            'accepts_connection_requests' => ['sometimes', 'boolean'],
            'thank_publicly' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();
        $preferences = $user->preferences;
        $indexingChanged = isset($data['indexing_opt_in']) && $preferences->indexing_opt_in !== (bool) $data['indexing_opt_in'];

        $thanksChanged = isset($data['thank_publicly']) && $preferences->thank_publicly !== (bool) $data['thank_publicly'];

        $user->preferences()->updateOrCreate(['user_id' => $user->id], $data);

        if ($indexingChanged) {
            UserConsent::record($user->id, 'search_indexing', (bool) $data['indexing_opt_in']);
        }

        if ($thanksChanged) {
            UserConsent::record($user->id, 'public_thanks', (bool) $data['thank_publicly']);
        }

        return back()->with('success', 'Privacy settings saved.');
    }
}
