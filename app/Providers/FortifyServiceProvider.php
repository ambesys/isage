<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Responses\SuccessfulPasswordResetLinkRequestResponse;
use Modules\Identity\Actions\GoogleSignIn;
use Modules\Identity\Actions\RegisterIndividual;
use Modules\Identity\Google\GoogleClient;
use Modules\Identity\Models\AcademicRole;
use Modules\Identity\Models\User;
use Modules\Integrations\Orcid\OrcidClient;
use Modules\Profiles\Actions\OrcidSignIn;
use Modules\Shared\Support\ClientNetwork;
use Symfony\Component\Intl\Countries;

/**
 * Fortify provides the authentication back end; every screen is our own Blade
 * view (resources/views/auth). Auth pages are noindex.
 */
class FortifyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Fortify::createUsersUsing(RegisterIndividual::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        // The same answer for an unknown address, so nobody can find out who has an account.
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, fn () => new SuccessfulPasswordResetLinkRequestResponse('passwords.sent'));

        Fortify::loginView(fn () => view('auth.login', ['google' => app(GoogleClient::class)->isEnabled(), 'orcid' => app(OrcidClient::class)->isEnabled()]));
        Fortify::registerView(fn (Request $request) => view('auth.register', [
            'roleGroups' => AcademicRole::groupedOptions(),
            'countries' => Countries::getNames(),
            'suggestedCountry' => $this->suggestedCountry($request),
            'google' => app(GoogleClient::class)->isEnabled(),
            'provenGoogle' => app(GoogleSignIn::class)->proven($request),
            'orcid' => app(OrcidClient::class)->isEnabled(),
            'provenOrcid' => app(OrcidSignIn::class)->proven($request),
        ]));
        Fortify::requestPasswordResetLinkView(fn () => view('auth.forgot-password'));
        Fortify::resetPasswordView(fn (Request $request) => view('auth.reset-password', ['request' => $request]));
        Fortify::verifyEmailView(fn () => view('auth.verify-email'));
        Fortify::twoFactorChallengeView(fn (Request $request) => view('auth.two-factor-challenge', [
            // Only after a correct password or a sign-in at Google or ORCID.
            'account' => User::query()->find($request->session()->get('login.id')),
        ]));
        Fortify::confirmPasswordView(fn () => view('auth.confirm-password'));

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.ClientNetwork::key($request->ip()));

            return [
                Limit::perMinute(5)->by($throttleKey),
                // One visitor trying many accounts. Generous, because a university can share one address.
                Limit::perMinute(30)->by('login|'.ClientNetwork::key($request->ip())),
            ];
        });

        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)->by($request->session()->get('login.id')));
    }

    /**
     * Cloudflare's country guess, used only to pre-select the sign-up field and
     * never stored. Unknown (XX), Tor (T1) and anything unexpected give null.
     */
    private function suggestedCountry(Request $request): ?string
    {
        $code = strtoupper((string) $request->header('CF-IPCountry'));

        return in_array($code, Countries::getCountryCodes(), true) ? $code : null;
    }
}
