<?php

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserConsent;
use Modules\Platform\Models\AuditLog;
use Modules\Platform\Services\BotProtection;

function registration(array $overrides = []): array
{
    return $overrides + [
        'given_name' => 'Grace',
        'family_name' => 'Hopper',
        'email' => 'grace@example.org',
        'password' => 'correct-horse-42',
        'password_confirmation' => 'correct-horse-42',
        'country_code' => 'US',
        'roles' => ['professor', 'peer_reviewer'],
        'primary_role' => 'professor',
        'age_confirmed' => '1',
        'terms' => '1',
    ];
}

it('shows the registration form with roles and keeps it out of search engines', function () {
    $this->get('/register')
        ->assertOk()
        ->assertSee('Join as an individual')
        ->assertSee('Postdoctoral Researcher')
        ->assertSee('noindex,nofollow', false);
});

it('registers an individual with several roles, a profile and consent records', function () {
    Notification::fake();

    $this->post('/register', registration())->assertRedirect('/app');

    $user = User::query()->where('email', 'grace@example.org')->firstOrFail();
    expect($user->name)->toBe('Grace Hopper')
        ->and($user->hasVerifiedEmail())->toBeFalse()
        ->and($user->academicRoles->pluck('code')->sort()->values()->all())->toBe(['peer_reviewer', 'professor'])
        ->and($user->primaryRole()->code)->toBe('professor')
        ->and($user->adult_attested_at)->not->toBeNull()
        ->and(profileOf($user)->username)->toBe('grace-hopper')
        ->and(profileOf($user)->country_code)->toBe('US')
        ->and(UserConsent::query()->where('user_id', $user->id)->pluck('consent_type')->all())->toContain('terms', 'privacy', 'age_attestation')
        ->and(AuditLog::query()->where('action', 'user.registered')->exists())->toBeTrue();

    Notification::assertSentTo($user, VerifyEmail::class);
});

it('gives the second person with the same name a distinct username', function () {
    $this->post('/register', registration());
    auth()->logout();
    $this->post('/register', registration(['email' => 'other@example.org']));

    expect(profileOf(User::query()->where('email', 'other@example.org')->first())->username)->toBe('grace-hopper-2');
});

it('rejects invalid registrations', function (array $overrides, string $field) {
    $this->post('/register', registration($overrides))->assertSessionHasErrors($field);
    expect(User::query()->count())->toBe(0);
})->with([
    'no roles' => [['roles' => [], 'primary_role' => ''], 'roles'],
    'unknown role' => [['roles' => ['wizard'], 'primary_role' => 'wizard'], 'roles.0'],
    'no main role' => [['primary_role' => ''], 'primary_role'],
    'invalid country' => [['country_code' => 'XX'], 'country_code'],
    'terms not accepted' => [['terms' => null], 'terms'],
    'age not confirmed' => [['age_confirmed' => null], 'age_confirmed'],
    'weak password' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
]);

it('needs only the main role', function () {
    $this->post('/register', array_diff_key(registration(), ['roles' => 1]))->assertRedirect('/app');
    expect(User::query()->sole()->academicRoles->pluck('code')->all())->toBe(['professor']);
});

it('rejects a duplicate e-mail regardless of case', function () {
    member(['email' => 'grace@example.org']);
    $this->post('/register', registration(['email' => 'Grace@Example.org']))->assertSessionHasErrors('email');
});

it('silently blocks bots that fill the honeypot field', function () {
    $this->post('/register', registration([BotProtection::HONEYPOT_FIELD => 'spam']))->assertSessionHasErrors('email');
    expect(User::query()->count())->toBe(0);
});

it('shows a person who missed the check what to do, next to the check', function () {
    config(['services.turnstile' => ['site_key' => 'site', 'secret' => 'secret']]);
    settings()->set(['features.turnstile' => true]);
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false])]);

    $this->from('/register')->post('/register', registration())->assertRedirect('/register');
    $this->get('/register')->assertSee(BotProtection::message());
    expect(User::query()->count())->toBe(0);
});

it('throttles repeated registrations from one IP', function () {
    foreach (range(1, 5) as $i) {
        $this->post('/register', registration(['email' => "u{$i}@example.org", 'terms' => null]));
    }
    $this->post('/register', registration(['email' => 'u6@example.org']))->assertStatus(429);
});

it('sends unverified members to the verification notice', function () {
    $user = member(['email_verified_at' => null]);
    $this->actingAs($user)->get('/app')->assertRedirect('/email/verify');
});

it('pre-selects the country Cloudflare reports, and leaves it blank when unknown', function (?string $header, ?string $selected) {
    $html = $this->withHeaders(array_filter(['CF-IPCountry' => $header]))->get('/register')->assertOk()->getContent();
    preg_match('/<select id="f-country_code".*?<\/select>/s', $html, $select);
    preg_match_all('/value="([A-Z]*)"\s+selected/', $select[0], $matches);

    expect($matches[1])->toBe($selected ? [$selected] : [])
        ->and(str_contains($html, 'Suggested from your connection'))->toBe($selected !== null);
})->with([
    'known country' => ['IN', 'IN'],
    'unknown' => ['XX', null],
    'Tor' => ['T1', null],
    'junk' => ['"><script>', null],
    'no header' => [null, null],
]);

it('stores the submitted country, not the suggested one', function () {
    Notification::fake();

    $this->withHeaders(['CF-IPCountry' => 'IN'])->post('/register', registration())->assertRedirect('/app');

    expect(profileOf(User::query()->where('email', 'grace@example.org')->firstOrFail())->country_code)->toBe('US');
});

it('tells signed-in members that they already have an account', function () {
    settings()->set(['registration.open' => true]);
    $this->get('/join')->assertOk()->assertSee('Join as an individual')->assertDontSee('You already have an account');

    $member = member();
    $this->actingAs($member)->get('/join')->assertOk()->assertSee('You already have an account')->assertSee($member->name)->assertSee('Sign out')->assertDontSee('Join as an individual');
    foreach (['/register', '/login'] as $page) {
        $this->get($page)->assertRedirect('/app');
    }
});

it('asks for the password once, and shows a certificate that fills in', function () {
    $this->get('/register')->assertOk()->assertDontSee('name="password_confirmation"', false)->assertSee('data-certificate-name', false)->assertSee('data-join-steps', false);
    $this->get('/join')->assertOk()->assertSee('data-certificate-name', false)->assertSee('What happens after you join');

    $this->post('/register', array_diff_key(registration(['title' => 'Prof.']), ['password_confirmation' => 1]))->assertRedirect('/app');
    expect(profileOf(User::query()->where('email', 'grace@example.org')->firstOrFail())->title)->toBe('Prof.');
});

it('shows only a sample certificate while sign-ups are closed', function () {
    settings()->set(['registration.open' => false]);
    $this->get('/join')->assertOk()->assertSee('Sample Member')->assertDontSee('data-certificate-name', false);
});
