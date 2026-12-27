<?php

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Models\User;
use Modules\Profiles\Actions\OrcidConnection;
use Modules\Profiles\Models\ProfileLink;

const SIGN_IN_ORCID = '0000-0002-1825-0097';

beforeEach(function () {
    Http::preventStrayRequests();
    config(['integrations.orcid' => ['environment' => 'sandbox', 'client_id' => 'APP-TEST', 'client_secret' => 'test-secret', 'terms_reviewed_on' => null]]);
    config(['integrations.orcid.terms_reviewed_on' => '2027-01-01']);
    settings()->set(['features.orcid' => true, 'registration.open' => true]);

    $this->start = function (): string {
        $url = $this->get('/login/orcid')->assertRedirectContains('https://sandbox.orcid.org/oauth/authorize?')->headers->get('Location');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        // ORCID must ask who is signing in, also when somebody is still signed in there.
        expect($query)->toMatchArray(['redirect_uri' => route('app.orcid.callback'), 'scope' => 'openid', 'prompt' => 'login']);

        return $query['state'];
    };
    $this->comeBack = function (string $orcid = SIGN_IN_ORCID) {
        Http::swap(new Factory);
        Http::fake(['sandbox.orcid.org/oauth/token' => Http::response(['orcid' => $orcid, 'name' => 'A Name', 'access_token' => 'secret-token'])]);

        return $this->get('/app/orcid/callback?code=abc&state='.($this->start)());
    };
    $this->form = fn (array $changes = []) => $changes + [
        'given_name' => 'Test', 'family_name' => 'Person', 'email' => 'test.person@example.org', 'password' => 'a-Long-pass-4821', 'password_confirmation' => 'a-Long-pass-4821',
        'country_code' => 'IN', 'roles' => ['independent_researcher'], 'primary_role' => 'independent_researcher', 'age_confirmed' => '1', 'terms' => '1',
    ];
});

it('signs in the member who proved the iD', function () {
    $user = member();
    app(OrcidConnection::class)->connect($user, SIGN_IN_ORCID);
    $this->get('/login')->assertSee('Sign in with ORCID');

    ($this->comeBack)()->assertRedirect('/app');
    $this->assertAuthenticatedAs($user);
});

it('still asks for the two-factor code', function () {
    $user = staff('super_admin');
    app(OrcidConnection::class)->connect($user, SIGN_IN_ORCID);

    ($this->comeBack)()->assertRedirect('/two-factor-challenge')->assertSessionHas('login.id', $user->id);
    $this->assertGuest();
    $this->get('/admin')->assertRedirect('/login');
    $user->forceFill(['name' => 'A <b>Person</b>', 'email' => 'some.person@example.org'])->save();
    $this->get('/two-factor-challenge')->assertOk()->assertSee('A <b>Person</b>')->assertSee('so•••n@example.org')->assertDontSee('some.person@example.org');
});

it('never opens an account through an iD that was only typed', function () {
    $user = member();
    $this->actingAs($user)->post('/app/profile/links', ['type' => 'orcid', 'value' => SIGN_IN_ORCID, 'visibility' => 'public'])->assertSessionHasNoErrors();
    auth()->logout();

    ($this->comeBack)()->assertRedirect('/register');
    $this->assertGuest();
});

it('stops working when the member disconnects ORCID', function () {
    $user = member();
    app(OrcidConnection::class)->connect($user, SIGN_IN_ORCID);
    app(OrcidConnection::class)->disconnect($user, true);

    ($this->comeBack)()->assertRedirect('/register');
    $this->assertGuest();
});

it('keeps a suspended member read-only', function () {
    $user = member();
    app(OrcidConnection::class)->connect($user, SIGN_IN_ORCID);
    $user->forceFill(['status' => AccountStatus::Suspended])->save();

    ($this->comeBack)()->assertRedirect('/app');
    $this->put('/app/profile/basics', [])->assertForbidden();
});

it('connects a proven iD to the new account', function () {
    ($this->comeBack)()->assertRedirect('/register');
    $this->get('/register')->assertOk()->assertSee(SIGN_IN_ORCID)->assertDontSee('A Name');
    $this->post('/register', ($this->form)())->assertRedirect('/app');

    $user = User::query()->where('email', 'test.person@example.org')->sole();
    expect(ProfileLink::query()->sole())->user_id->toBe($user->id)->value->toBe(SIGN_IN_ORCID)->status->toBe('verified')
        ->and($user->hasVerifiedEmail())->toBeFalse()
        ->and(session('orcid.proven'))->toBeNull();
});

it('forgets the proven iD after an hour, and creates the account without it if someone else took it', function (Closure $meanwhile) {
    ($this->comeBack)();
    $meanwhile();
    $this->post('/register', ($this->form)())->assertRedirect('/app');
    expect(ProfileLink::query()->where('user_id', User::query()->where('email', 'test.person@example.org')->sole()->id)->exists())->toBeFalse();
})->with([
    'too late' => [fn () => test()->travel(61)->minutes()],
    'taken' => [fn () => app(OrcidConnection::class)->connect(member(), SIGN_IN_ORCID)],
]);

it('creates nothing while sign-ups are closed', function () {
    settings()->set(['registration.open' => false]);
    ($this->comeBack)()->assertRedirect('/login')->assertSessionHas('error', fn (string $e) => str_contains($e, 'sign-ups are closed') && str_contains($e, SIGN_IN_ORCID));
    expect(session('orcid.proven'))->toBeNull();
    $this->assertGuest();
});

it('refuses an answer that this visitor did not ask for', function () {
    app(OrcidConnection::class)->connect(member(), SIGN_IN_ORCID);
    $this->get('/app/orcid/callback?code=abc&state=guess')->assertRedirect('/login')->assertSessionHas('error');

    $state = ($this->start)();
    $this->actingAs(member())->get('/app/orcid/callback?code=abc&state='.$state)->assertSessionHas('error'); // signed in to another account since
    Http::assertNothingSent();
});

it('is not offered while ORCID is off, or to someone who is signed in', function () {
    $this->actingAs(member())->get('/login/orcid')->assertRedirect();
    auth()->logout();
    settings()->set(['features.orcid' => false]);
    $this->get('/login/orcid')->assertNotFound();
    $this->get('/login')->assertOk()->assertDontSee('ORCID');
    $this->get('/register')->assertOk()->assertDontSee('ORCID');
});

it('shows the way to a new account, or says that sign-ups are closed', function () {
    foreach (['/login', '/forgot-password'] as $page) {
        $this->get($page)->assertSee('href="'.route('register').'"', false)->assertDontSee('closed at the moment');
    }
    $this->get('/login')->assertSee('you can create one with it');

    settings()->set(['registration.open' => false]);
    foreach (['/login', '/forgot-password'] as $page) {
        $this->get($page)->assertDontSee('href="'.route('register').'"', false)->assertSee('Sign-ups are closed at the moment');
    }
    $this->get('/login')->assertDontSee('you can create one with it')->assertSee('must already be connected');
});
