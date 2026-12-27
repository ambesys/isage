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
use Modules\Identity\Models\UserConsent;
use Modules\Platform\Services\Audit;

class SettingsController
{
    public function security(Request $request, GoogleClient $google, GoogleSignIn $googleSignIn): Response
    {
        $user = $request->user();

        return Inertia::render('App/Settings/Security', [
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

    public function privacy(Request $request): Response
    {
        $preferences = $request->user()->preferences;

        return Inertia::render('App/Settings/Privacy', [
            'preferences' => [
                'indexing_opt_in' => $preferences->indexing_opt_in,
                'show_in_directories' => $preferences->show_in_directories,
                'open_to_review' => $preferences->open_to_review,
                'open_to_expert_requests' => $preferences->open_to_expert_requests,
                'accepts_connection_requests' => $preferences->accepts_connection_requests,
            ],
        ]);
    }

    public function updatePrivacy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'indexing_opt_in' => ['required', 'boolean'],
            'show_in_directories' => ['required', 'boolean'],
            'open_to_review' => ['sometimes', 'boolean'],
            'open_to_expert_requests' => ['sometimes', 'boolean'],
            'accepts_connection_requests' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();
        $preferences = $user->preferences;
        $indexingChanged = $preferences->indexing_opt_in !== (bool) $data['indexing_opt_in'];

        $user->preferences()->updateOrCreate(['user_id' => $user->id], $data);

        if ($indexingChanged) {
            UserConsent::record($user->id, 'search_indexing', (bool) $data['indexing_opt_in']);
        }

        return back()->with('success', 'Privacy settings saved.');
    }
}
