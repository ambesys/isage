<?php

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Modules\Identity\Models\AccountDeletionRequest;
use Modules\Identity\Models\EmailChange;
use Modules\Identity\Models\SignInAccount;
use Modules\Identity\Models\User;
use Modules\Profiles\Actions\OrcidConnection;
use Modules\Profiles\Models\ProfileLink;

const NO_PASSWORD_ORCID = '0000-0002-1825-0097';
const NEW_PASSWORD = 'a-Long-pass-4821';

beforeEach(function () {
    Http::preventStrayRequests();
    Notification::fake();
    config([
        'integrations.google' => ['client_id' => 'test-client', 'client_secret' => 'test-secret'],
        'integrations.orcid' => ['environment' => 'sandbox', 'client_id' => 'APP-TEST', 'client_secret' => 'test-secret', 'terms_reviewed_on' => '2027-01-01'],
    ]);
    settings()->set(['features.google' => true, 'features.orcid' => true, 'registration.open' => true]);

    $this->google = function (string $from = '/login/google', string $subject = '1122334455') {
        parse_str((string) parse_url($this->get($from)->headers->get('Location'), PHP_URL_QUERY), $query);
        $claims = ['iss' => 'https://accounts.google.com', 'aud' => 'test-client', 'exp' => now()->addHour()->timestamp, 'nonce' => $query['nonce'], 'sub' => $subject, 'email' => 'test.person@gmail.com', 'email_verified' => true, 'given_name' => 'Test', 'family_name' => 'Person'];
        Http::swap(new Factory);
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['id_token' => 'x.'.rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=').'.x'])]);

        return $this->get('/login/google/callback?code=abc&state='.$query['state']);
    };
    $this->orcid = function (string $from = '/login/orcid', string $orcid = NO_PASSWORD_ORCID) {
        parse_str((string) parse_url($this->get($from)->headers->get('Location'), PHP_URL_QUERY), $query);
        Http::swap(new Factory);
        Http::fake(['sandbox.orcid.org/oauth/token' => Http::response(['orcid' => $orcid, 'access_token' => 'secret-token'])]);

        return $this->get('/app/orcid/callback?code=abc&state='.$query['state']);
    };
    $this->form = fn (array $changes = []) => $changes + [
        'given_name' => 'Test', 'family_name' => 'Person', 'email' => 'test.person@gmail.com', 'country_code' => 'IN',
        'roles' => ['independent_researcher'], 'primary_role' => 'independent_researcher', 'age_confirmed' => '1', 'terms' => '1',
    ];
    $this->withoutPassword = function (bool $google = true, bool $orcid = false): User {
        $user = member();
        $user->forceFill(['has_password' => false])->save();
        if ($google) {
            SignInAccount::query()->create(['user_id' => $user->id, 'provider' => 'google', 'subject' => '1122334455']);
        }
        if ($orcid) {
            app(OrcidConnection::class)->connect($user, NO_PASSWORD_ORCID);
        }

        return $user;
    };
    $this->confirmed = fn () => $this->withSession(['auth.password_confirmed_at' => time()]);
});

it('asks for a password only when nothing else was proven', function () {
    $this->get('/register')->assertSee('name="password"', false);
    $this->post('/register', ($this->form)())->assertSessionHasErrors('password');
    expect(User::query()->count())->toBe(0);
});

it('lets people join with Google or ORCID and without a password', function (string $way) {
    ($this->{$way})()->assertRedirect('/register');
    $this->get('/register')->assertOk()->assertDontSee('name="password"', false)->assertSee('You need no password');
    $this->post('/register', ($this->form)())->assertSessionHasNoErrors();
    $user = User::query()->sole();
    expect($user->has_password)->toBeFalse()->and($user->password)->not->toBeEmpty();

    auth()->logout();
    ($this->{$way})()->assertRedirect('/app');
    $this->assertAuthenticatedAs($user);
})->with(['google', 'orcid']);

it('still takes a password that somebody sends, and checks it', function () {
    ($this->google)();
    $this->post('/register', ($this->form)(['password' => 'short', 'password_confirmation' => 'short']))->assertSessionHasErrors('password');
    $this->post('/register', ($this->form)(['password' => NEW_PASSWORD, 'password_confirmation' => NEW_PASSWORD]))->assertSessionHasNoErrors();
    expect(User::query()->sole()->has_password)->toBeTrue();
});

it('asks for a password again when the proof is too old', function () {
    ($this->google)();
    $this->travel(61)->minutes();
    $this->get('/register')->assertSee('name="password"', false);
    $this->post('/register', ($this->form)())->assertSessionHasErrors('password');
});

it('confirms with Google or ORCID instead of a password', function (string $way) {
    $user = ($this->withoutPassword)($way === 'google', $way === 'orcid');
    $this->actingAs($user)->get('/app/settings/account')->assertRedirect('/user/confirm-password');
    $this->get('/user/confirm-password')->assertOk()->assertSee('/user/confirm-password/'.$way)->assertDontSee('name="password"', false);

    ($this->{$way})('/user/confirm-password/'.$way)->assertRedirect('/app/settings/account');
    $this->get('/app/settings/account')->assertOk();
    // Before something important it must have been a short time ago.
    $this->travel(20)->minutes();
    $this->get('/app/settings/account')->assertOk();
    $this->get('/app/settings/confirm/data')->assertRedirect('/user/confirm-password');
    ($this->{$way})('/user/confirm-password/'.$way)->assertRedirect('/app/settings/confirm/data');
    $this->get('/app/settings/confirm/data')->assertRedirect('/app/settings/data');
})->with(['google', 'orcid']);

it('does not confirm with somebody else\'s account, and connects nothing', function () {
    $this->actingAs($user = ($this->withoutPassword)(true, true));
    ($this->google)('/user/confirm-password/google', '999')->assertRedirect('/user/confirm-password')->assertSessionHas('error')->assertSessionMissing('auth.password_confirmed_at');
    ($this->orcid)('/user/confirm-password/orcid', '0000-0001-5109-3700')->assertRedirect('/user/confirm-password')->assertSessionHas('error')->assertSessionMissing('auth.password_confirmed_at');
    expect(SignInAccount::query()->sole()->subject)->toBe('1122334455')->and(ProfileLink::query()->where('user_id', $user->id)->sole()->value)->toBe(NO_PASSWORD_ORCID);
});

it('keeps asking members who have a password for it', function () {
    $user = ($this->withoutPassword)(true, true);
    $user->forceFill(['has_password' => true])->save();
    $this->actingAs($user)->get('/user/confirm-password')->assertSee('name="password"', false)->assertDontSee('/user/confirm-password/google');
    $this->get('/user/confirm-password/google')->assertNotFound();
    $this->get('/user/confirm-password/orcid')->assertNotFound();
    ($this->confirmed)()->post('/app/settings/account/email', ['email' => 'new@example.org'])->assertSessionHasErrors('password');
    $this->post('/app/settings/data/delete', ['confirm' => '1'])->assertSessionHasErrors('password');
    $this->put('/app/settings/password', ['password' => NEW_PASSWORD, 'password_confirmation' => NEW_PASSWORD])->assertSessionHasErrors(['current_password'], null, 'updatePassword');
});

it('sets a first password, changes the address and closes the account only after a recent confirmation', function () {
    $user = ($this->withoutPassword)();
    $tries = [
        fn () => $this->post('/app/settings/account/email', ['email' => 'new@example.org']),
        fn () => $this->put('/app/settings/password', ['password' => NEW_PASSWORD, 'password_confirmation' => NEW_PASSWORD]),
        fn () => $this->post('/app/settings/data/delete', ['confirm' => '1']),
    ];
    $this->actingAs($user);
    foreach ($tries as $try) {
        $try()->assertSessionHasErrors();
    }
    $this->withSession(['auth.password_confirmed_at' => time() - 1000]);
    foreach ($tries as $try) {
        $try()->assertSessionHasErrors();
    }
    expect(EmailChange::query()->count() + AccountDeletionRequest::query()->count())->toBe(0)->and($user->fresh()->has_password)->toBeFalse();

    ($this->confirmed)();
    $tries[0]()->assertSessionHasNoErrors();
    expect(EmailChange::query()->sole()->new_email)->toBe('new@example.org');
    $tries[2]()->assertSessionHasNoErrors();
    expect(AccountDeletionRequest::query()->count())->toBe(1);
});

it('has a normal password once one is set', function () {
    $this->actingAs($user = ($this->withoutPassword)());
    ($this->confirmed)()->put('/app/settings/password', ['password' => NEW_PASSWORD, 'password_confirmation' => NEW_PASSWORD])->assertSessionHasNoErrors();
    expect($user->fresh()->has_password)->toBeTrue()->and(Hash::check(NEW_PASSWORD, $user->fresh()->password))->toBeTrue();
});

it('can always get a password by e-mail', function () {
    $user = ($this->withoutPassword)();
    $this->post('/reset-password', ['token' => Password::createToken($user), 'email' => $user->email, 'password' => NEW_PASSWORD, 'password_confirmation' => NEW_PASSWORD])->assertSessionHasNoErrors();
    expect($user->fresh()->has_password)->toBeTrue();
});

it('never ends the last way to sign in', function () {
    $this->actingAs($user = ($this->withoutPassword)(true, true));
    ($this->confirmed)();
    // With both, either one may go. Then the other one stays.
    $this->delete('/app/settings/google')->assertSessionHas('success');
    $link = ProfileLink::query()->where('user_id', $user->id)->sole();
    foreach ([true, false] as $keep) {
        $this->delete('/app/orcid', ['keep' => $keep])->assertSessionHas('error', fn (string $text) => str_contains($text, 'only way to sign in'));
    }
    $this->delete('/app/profile/links/'.$link->ulid)->assertSessionHas('error');
    $this->put('/app/profile/links/'.$link->ulid, ['type' => 'orcid', 'value' => '0000-0001-5109-3700', 'visibility' => 'public'])->assertSessionHas('error');
    expect($link->fresh()->status)->toBe('verified')->and($link->fresh()->value)->toBe(NO_PASSWORD_ORCID);
    $this->put('/app/profile/links/'.$link->ulid, ['type' => 'orcid', 'value' => NO_PASSWORD_ORCID, 'visibility' => 'private'])->assertSessionHas('success');

    $user->forceFill(['has_password' => true])->save();
    $this->actingAs($user->fresh())->delete('/app/profile/links/'.$link->ulid)->assertSessionHas('success');
    expect(ProfileLink::query()->count())->toBe(0);
});

it('does not count a way that is switched off', function () {
    $this->actingAs(($this->withoutPassword)(true, true));
    settings()->set(['features.orcid' => false]);
    ($this->confirmed)()->delete('/app/settings/google')->assertSessionHas('error');
    expect(SignInAccount::query()->count())->toBe(1);
});
