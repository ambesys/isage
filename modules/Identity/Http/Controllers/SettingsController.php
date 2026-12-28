<?php

namespace Modules\Identity\Http\Controllers;

use App\Actions\Fortify\UpdateUserPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Actions\GoogleSignIn;
use Modules\Identity\Contracts\SignInMethod;
use Modules\Identity\Events\PasswordChanged;
use Modules\Identity\Google\GoogleClient;
use Modules\Identity\Models\EmailChange;
use Modules\Identity\Models\UserConsent;
use Modules\Platform\Services\Audit;

class SettingsController
{
    public function account(Request $request, GoogleClient $google, GoogleSignIn $googleSignIn): Response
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
            'methods' => [
                'google' => ['enabled' => $google->isEnabled(), 'connected_at' => $googleSignIn->accountOf($user)?->created_at->isoFormat('D MMMM YYYY')],
                ...collect(app()->tagged('sign-in-methods'))->mapWithKeys(fn (SignInMethod $method) => [$method->key() => $method->status($user)]),
            ],
            'status' => session('status'),
            'csrf' => csrf_token(),
        ]);
    }

    public function updatePassword(Request $request, UpdateUserPassword $updater, Audit $audit): RedirectResponse
    {
        $user = $request->user();
        $updater->update($user, $request->only('current_password', 'password', 'password_confirmation'));
        $audit->record('user.password_changed', $user);
        PasswordChanged::dispatch($user);

        return back()->with('success', 'Password updated.');
    }

    /** Used by Settings → Privacy and by Edit profile → Visibility. Each sends only its own choices. */
    public function updatePrivacy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'indexing_opt_in' => ['sometimes', 'boolean'],
            'show_in_directories' => ['sometimes', 'boolean'],
            'open_to_review' => ['sometimes', 'boolean'],
            'open_to_expert_requests' => ['sometimes', 'boolean'],
            'accepts_connection_requests' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();
        $preferences = $user->preferences;
        $indexingChanged = isset($data['indexing_opt_in']) && $preferences->indexing_opt_in !== (bool) $data['indexing_opt_in'];

        $user->preferences()->updateOrCreate(['user_id' => $user->id], $data);

        if ($indexingChanged) {
            UserConsent::record($user->id, 'search_indexing', (bool) $data['indexing_opt_in']);
        }

        return back()->with('success', 'Privacy settings saved.');
    }
}
