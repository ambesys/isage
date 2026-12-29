<?php

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\SignInAccount;
use Modules\Identity\Models\User;
use Modules\Identity\Services\IdentityPersonalData;
use Modules\Membership\Models\Membership;
use Modules\Notifications\Notifications\PlatformNotice;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['integrations.google' => ['client_id' => 'test-client', 'client_secret' => 'test-secret']]);
    settings()->set(['features.google' => true, 'registration.open' => true]);

    $this->query = function (string $url): array {
        expect($url)->toStartWith('https://accounts.google.com/o/oauth2/v2/auth?');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query;
    };
    $this->return = function (array $query, array $claims = []) {
        $claims += ['iss' => 'https://accounts.google.com', 'aud' => 'test-client', 'exp' => now()->addHour()->timestamp, 'nonce' => $query['nonce'], 'sub' => '1122334455', 'email' => 'Test.Person@gmail.com', 'email_verified' => true, 'given_name' => 'Test', 'family_name' => 'Person'];
        $token = 'x.'.rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=').'.x';
        Http::swap(new Factory);
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['id_token' => $token, 'access_token' => 'secret-token'])]);

        return $this->get('/login/google/callback?code=abc&state='.$query['state']);
    };
    $this->google = fn (array $claims = []) => ($this->return)(($this->query)($this->get('/login/google')->headers->get('Location')), $claims);
    $this->link = fn (User $user, string $subject = '1122334455') => SignInAccount::query()->create(['user_id' => $user->id, 'provider' => 'google', 'subject' => $subject]);
    $this->form = fn (array $changes = []) => $changes + [
        'given_name' => 'Test', 'family_name' => 'Person', 'email' => 'test.person@gmail.com', 'password' => 'a-Long-pass-4821', 'password_confirmation' => 'a-Long-pass-4821',
        'country_code' => 'IN', 'roles' => ['independent_researcher'], 'primary_role' => 'independent_researcher', 'age_confirmed' => '1', 'terms' => '1',
    ];
});

it('asks Google which account to use, and for as little as possible', function () {
    $query = ($this->query)($this->get('/login/google')->headers->get('Location'));
    expect($query)->toMatchArray(['prompt' => 'select_account', 'scope' => 'openid email profile', 'redirect_uri' => route('login.google.callback'), 'code_challenge_method' => 'S256'])->not->toHaveKey('access_type');
    ($this->return)($query);
    $sent = Http::recorded()->sole()[0];
    expect(rtrim(strtr(base64_encode(hash('sha256', $sent['code_verifier'], true)), '+/', '-_'), '='))->toBe($query['code_challenge']);
});

it('signs in a member who connected Google, also after the address at Google changed', function () {
    ($this->link)($user = member());
    $this->get('/login')->assertSee('Sign in with Google');
    ($this->google)(['email' => 'new.address@example.org', 'email_verified' => false])->assertRedirect('/app');
    $this->assertAuthenticatedAs($user);
});

it('still asks for the two-factor code', function () {
    ($this->link)($user = staff('super_admin'));
    ($this->google)()->assertRedirect('/two-factor-challenge')->assertSessionHas('login.id', $user->id);
    $this->assertGuest();
});

it('opens an existing account only when both sides proved the address', function (array $account, array $claims, ?bool $opens) {
    Notification::fake();
    $user = member($account + ['email' => 'test.person@gmail.com']);
    $response = ($this->google)($claims);
    if ($opens) {
        $response->assertRedirect('/app');
        $this->assertAuthenticatedAs($user);
        Notification::assertSentTo($user, PlatformNotice::class, fn ($n) => $n->noticeTitle === 'Google sign-in was connected');
    } elseif ($opens === null) { // somebody else: a new account
        $response->assertRedirect('/register');
        $this->assertGuest();
        expect(SignInAccount::query()->count())->toBe(0);
    } else {
        $response->assertRedirect('/login')->assertSessionHas('error');
        $this->assertGuest();
        expect(SignInAccount::query()->count())->toBe(0);
    }
})->with([
    'Gmail' => [[], [], true],
    'Gmail, dots written differently' => [['email' => 'testperson@gmail.com'], [], true],
    'Gmail, more dots here' => [['email' => 't.est.per.son@googlemail.com'], [], true],
    'dots differ, not confirmed here' => [['email' => 'testperson@gmail.com', 'email_verified_at' => null], [], false],
    'dots matter outside Gmail' => [['email' => 'aname@uni.example.org'], ['email' => 'a.name@uni.example.org', 'hd' => 'uni.example.org'], null],
    'another Gmail name' => [['email' => 'test.persons@gmail.com'], [], null],
    'Workspace' => [['email' => 'a@uni.example.org'], ['email' => 'a@uni.example.org', 'hd' => 'uni.example.org'], true],
    'address not confirmed here' => [['email_verified_at' => null], [], false],
    'another company\'s address' => [['email' => 'a@example.org'], ['email' => 'a@example.org'], false],
    'not confirmed at Google' => [[], ['email_verified' => false], false],
]);

it('does not replace a Google account that is already connected', function () {
    ($this->link)(member(['email' => 'test.person@gmail.com']), 'other-subject');
    ($this->google)()->assertRedirect('/login')->assertSessionHas('error');
    $this->assertGuest();
});

it('starts a new account with the sign-up form, without a second confirmation', function () {
    Notification::fake();
    ($this->google)()->assertRedirect('/register');
    $this->assertGuest();
    expect(User::query()->count())->toBe(0);
    $this->get('/register')->assertOk()->assertSee('Google confirmed your address: test.person@gmail.com')->assertSee('value="Test"', false);

    $this->post('/register', ($this->form)())->assertSessionHasNoErrors();
    $user = User::query()->sole();
    expect($user->hasVerifiedEmail())->toBeTrue()->and(SignInAccount::query()->sole()->user_id)->toBe($user->id)
        ->and(Membership::query()->where('user_id', $user->id)->exists())->toBeTrue();
    Notification::assertNotSentTo($user, VerifyEmail::class);
    Notification::assertSentToTimes($user, PlatformNotice::class, 1);
    $this->get('/app')->assertRedirect('/app/profile/setup'); // signed in; new members start with the setup steps
});

it('confirms another address by e-mail as usual', function (array $claims, string $email) {
    ($this->google)($claims);
    $this->post('/register', ($this->form)(['email' => $email]))->assertSessionHasNoErrors();
    expect(User::query()->sole()->hasVerifiedEmail())->toBeFalse()->and(SignInAccount::query()->count())->toBe(1);
})->with([
    'changed in the form' => [[], 'someone.else@example.org'],
    'not Google\'s own address' => [['email' => 'a@example.org'], 'a@example.org'],
]);

it('refuses answers that are not for us or not for this visit', function (array $claims) {
    ($this->link)(member());
    ($this->google)($claims)->assertRedirect('/login')->assertSessionHas('error');
    $this->assertGuest();
})->with([[['iss' => 'https://evil.example']], [['aud' => 'other-client']], [['exp' => 1]], [['nonce' => 'other']], [['sub' => '']], [['sub' => 5]]]);

it('refuses a wrong, repeated or cancelled return, and a silent Google', function () {
    ($this->link)(member());
    $query = ($this->query)($this->get('/login/google')->headers->get('Location'));
    $this->get('/login/google/callback?code=abc&state=wrong')->assertSessionHas('error');
    ($this->return)($query)->assertSessionHas('error'); // used up by the first try
    $query = ($this->query)($this->get('/login/google')->headers->get('Location'));
    $this->get('/login/google/callback?error=access_denied&state='.$query['state'])->assertSessionHas('error', 'You did not continue with Google. Nothing has changed.');
    $query = ($this->query)($this->get('/login/google')->headers->get('Location'));
    Http::swap(new Factory);
    Http::fake(['*' => Http::response(['error' => 'invalid_grant'], 400)]);
    $this->get('/login/google/callback?code=abc&state='.$query['state'])->assertRedirect('/login')->assertSessionHas('error');
    $this->assertGuest();
});

it('can be connected and disconnected in the settings, after the password', function () {
    Notification::fake();
    $user = member();
    $this->actingAs($user)->post('/app/settings/google')->assertRedirect('/user/confirm-password');
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $start = fn () => ($this->query)($this->post('/app/settings/google', [], ['X-Inertia' => 'true'])->assertStatus(409)->headers->get('X-Inertia-Location'));
    ($this->return)($start())->assertRedirect('/app/settings/account')->assertSessionHas('success');
    expect(SignInAccount::query()->sole()->user_id)->toBe($user->id);

    $this->actingAs(member())->withSession(['auth.password_confirmed_at' => time()]);
    ($this->return)($start())->assertSessionHas('error', 'Another member already uses this Google account.');

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->delete('/app/settings/google')->assertSessionHas('success');
    expect(SignInAccount::query()->count())->toBe(0);
    Notification::assertSentToTimes($user, PlatformNotice::class, 2);
});

it('is not reachable while it is off or has no keys', function () {
    settings()->set(['features.google' => false]);
    $this->get('/login/google')->assertNotFound();
    $this->get('/login/google/callback')->assertNotFound();
    $this->get('/login')->assertDontSee('Google');
    config(['integrations.google.client_secret' => null]);
    $this->actingAs(staff('super_admin'))->put('/admin/settings', ['values' => ['features.google' => true]])->assertSessionHasErrors();
});

it('creates nobody while sign-ups are closed', function () {
    settings()->set(['registration.open' => false]);
    ($this->google)()->assertRedirect('/login')->assertSessionHas('error', fn (string $text) => str_contains($text, 'test.person@gmail.com'));
    expect(session()->has('google.proven'))->toBeFalse();
});

it('is part of the export and goes with the account', function () {
    ($this->link)($user = member());
    $data = app(IdentityPersonalData::class);
    expect($data->export($user->id)['sign_in_accounts'][0]['account_number'])->toBe('1122334455');
    $data->anonymise($user->id);
    expect(SignInAccount::query()->count())->toBe(0);
});
