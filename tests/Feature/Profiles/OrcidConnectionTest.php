<?php

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Orcid\OrcidClient;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Platform\Models\AuditLog;
use Modules\Profiles\Contracts\ClaimBadges;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\ProfileLink;
use Modules\Profiles\Services\ProfilesPersonalData;
use Modules\Verification\Models\VerificationClaim;

const PROVEN_ORCID = '0000-0002-1825-0097';
const OTHER_ORCID = '0000-0002-1694-233X';

beforeEach(function () {
    Http::preventStrayRequests();
    config(['integrations.orcid' => ['environment' => 'sandbox', 'client_id' => 'APP-TEST', 'client_secret' => 'test-secret', 'terms_reviewed_on' => '2027-01-01']]);
    settings()->set(['features.orcid' => true]);
    config(['integrations.orcid.terms_reviewed_on' => null]); // only the live site needs it
    $this->user = member();
    $this->withSession(['auth.password_confirmed_at' => time()]);
    profileOf($this->user)->update(['visibility' => 'public']);
    $this->state = function (User $user): string {
        $url = $this->actingAs($user)->post('/app/orcid/connect')->assertRedirectContains('https://sandbox.orcid.org/oauth/authorize?')->headers->get('Location');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        expect($query)->toMatchArray(['client_id' => 'APP-TEST', 'scope' => 'openid', 'prompt' => 'login', 'response_type' => 'code', 'redirect_uri' => route('app.orcid.callback')])->not->toHaveKey('client_secret');

        return $query['state'];
    };
    $this->connect = function (User $user, string $orcid = PROVEN_ORCID) {
        Http::swap(new Factory);
        Http::fake(['sandbox.orcid.org/oauth/token' => Http::response(['orcid' => $orcid, 'name' => 'A Name', 'access_token' => 'secret-token', 'refresh_token' => 'secret-refresh'])]);

        return $this->get('/app/orcid/callback?code=abc&state='.($this->state)($user));
    };
    $this->type = fn (User $user, string $orcid = PROVEN_ORCID) => $this->actingAs($user)->post('/app/profile/links', ['type' => 'orcid', 'value' => $orcid, 'visibility' => 'public'])->assertSessionHasNoErrors();
    $this->linkOf = fn (User $user) => ProfileLink::query()->where('user_id', $user->id)->where('type', 'orcid')->first();
    $this->public = fn (User $user) => tap($this, fn () => auth()->logout())->get('/profile/'.profileOf($user)->username)->assertOk();
});

it('is off by default and cannot be used', function () {
    expect(settings()->definitions()['features.orcid']['default'])->toBeFalse();
    settings()->set(['features.orcid' => false]);

    $this->actingAs($this->user)->post('/app/orcid/connect')->assertNotFound();
    $this->get('/app/orcid/callback?code=abc&state=x')->assertNotFound();
    $this->get('/app/profile/panel/links')->assertInertia(fn ($p) => $p->where('orcid', ['available' => false, 'connected' => null]));
});

it('is on only when everything it needs is there', function (array $changes, bool $production, bool $expected) {
    config(['integrations.orcid' => $changes + config('integrations.orcid')]);
    if ($production) {
        app()->detectEnvironment(fn () => 'production');
    }
    expect(app(OrcidClient::class)->isEnabled())->toBe($expected);
})->with([
    'sandbox on a test site' => [[], false, true],
    'sandbox on the live site' => [[], true, false],
    'no secret' => [['client_secret' => null], false, false],
    'real iDs without a terms review' => [['environment' => 'production'], true, false],
    'real iDs after a terms review' => [['environment' => 'production', 'terms_reviewed_on' => '2027-01-31'], true, true],
    'an unknown environment' => [['environment' => 'live'], false, false],
]);

it('proves an iD, replaces the typed one and keeps nothing else from ORCID', function () {
    ($this->type)($this->user, OTHER_ORCID);
    ($this->public)($this->user)->assertSee('https://orcid.org/'.OTHER_ORCID)->assertSee('ORCID-iD_icon-unauthenticated.png')->assertDontSee('ORCID-iD_icon-vector.svg');
    [$users, $profiles] = [User::query()->count(), IndividualProfile::query()->count()];
    ($this->connect)($this->user)->assertRedirect('/app/settings/account')->assertSessionHas('success');

    $row = DB::table('linked_identifiers')->where('user_id', $this->user->id)->sole();
    expect([$row->value, $row->status, $row->source, $row->exclusive_key])->toBe([PROVEN_ORCID, 'verified', 'oauth', 'orcid:'.PROVEN_ORCID])
        ->and(json_encode([$row, AuditLog::query()->get(), VerificationClaim::query()->with(['events', 'request'])->get(), session()->all()]))->not->toContain('secret-token')->not->toContain('secret-refresh')->not->toContain('A Name')
        ->and([User::query()->count(), IndividualProfile::query()->count()])->toBe([$users, $profiles])
        ->and(app(ClaimBadges::class)->summary($this->user->id))->toBe('Identity linked');
    Http::assertSent(fn (ClientRequest $r) => $r['code'] === 'abc' && $r['client_secret'] === 'test-secret' && $r['redirect_uri'] === route('app.orcid.callback'));

    ($this->public)($this->user)->assertSee('ORCID iD authenticated · '.now()->format('M Y'))->assertSee('images/orcid/ORCID-iD_icon-vector.svg')->assertSee('https://orcid.org/')->assertDontSee('ORCID-iD_icon-unauthenticated.png');
    ($this->connect)($this->user); // again changes nothing
    expect(VerificationClaim::query()->count())->toBe(1);
});

it('refuses a sign-in that this member did not start', function () {
    $this->actingAs($this->user)->get('/app/orcid/callback?code=abc&state=guess')->assertSessionHas('error');

    $state = ($this->state)($this->user);
    $this->get('/app/orcid/callback?code=abc&state=guess')->assertSessionHas('error');
    $this->get('/app/orcid/callback?code=abc&state='.$state)->assertSessionHas('error'); // used up by the wrong guess

    $state = ($this->state)($this->user);
    $this->actingAs(member())->get('/app/orcid/callback?code=abc&state='.$state)->assertSessionHas('error');

    $state = ($this->state)($this->user);
    $this->travel(11)->minutes();
    $this->get('/app/orcid/callback?code=abc&state='.$state)->assertSessionHas('error');

    Http::assertNothingSent();
    expect(ProfileLink::query()->count())->toBe(0);
});

it('changes nothing when the member says no or ORCID fails', function (string $query, mixed $answer) {
    Http::fake(['sandbox.orcid.org/*' => $answer]);
    $state = ($this->state)($this->user);
    $this->get("/app/orcid/callback?{$query}&state={$state}")->assertRedirect('/app/settings/account')->assertSessionHas('error');
    expect(ProfileLink::query()->count())->toBe(0);
})->with([
    'the member said no' => ['error=access_denied', fn () => Http::response()],
    'an error' => ['code=abc', fn () => Http::response(['error' => 'invalid_grant'], 400)],
    'no iD' => ['code=abc', fn () => Http::response(['access_token' => 'x'])],
    'a wrong check digit' => ['code=abc', fn () => Http::response(['orcid' => '0000-0002-1825-0098'])],
    'no connection' => ['code=abc', fn () => Http::failedConnection()],
]);

it('hides the same iD on other profiles until the proof ends', function () {
    Notification::fake();
    [$before, $after] = [member(), member()];
    profileOf($before)->update(['visibility' => 'public']);
    ($this->type)($before);
    ($this->connect)($this->user)->assertSessionHas('success');
    ($this->type)($after);

    expect(($this->linkOf)($before)->status)->toBe('disputed')->and(($this->linkOf)($after)->status)->toBe('disputed');
    Notification::assertSentTo($before, PlatformNotice::class);
    ($this->public)($before)->assertDontSee(PROVEN_ORCID);
    $this->actingAs($before)->get('/app/profile/panel/links')->assertInertia(fn ($p) => $p->where('section.items.0.summary.meta', fn (string $meta) => str_starts_with($meta, 'Hidden.')));

    ($this->connect)($before)->assertSessionHas('error'); // proven twice, but it stays with the first account
    expect(($this->linkOf)($this->user)->status)->toBe('verified');

    $this->actingAs($this->user)->delete('/app/orcid', ['keep' => true])->assertSessionHas('success');
    expect(($this->linkOf)($this->user)->status)->toBe('self_reported')->and(($this->linkOf)($before)->status)->toBe('self_reported')->and(($this->linkOf)($after)->status)->toBe('self_reported')
        ->and(VerificationClaim::query()->sole()->status->value)->toBe('withdrawn');
    ($this->public)($this->user)->assertSee('ORCID-iD_icon-unauthenticated.png')->assertDontSee('ORCID iD authenticated');
});

it('ends the proof whichever way the iD goes', function (Closure $end) {
    ($this->connect)($this->user)->assertSessionHas('success');
    $end->call($this, ($this->linkOf)($this->user));

    expect(LinkedIdentifier::holderOf('orcid', PROVEN_ORCID)?->id)->toBeNull()
        ->and(VerificationClaim::query()->approvedNow()->count())->toBe(0)
        ->and(app(ClaimBadges::class)->summary($this->user->id))->toBe('Registered member');
})->with([
    'disconnected and removed' => [fn () => $this->delete('/app/orcid', ['keep' => false])->assertSessionHas('success')],
    'removed from the list' => [fn ($link) => $this->delete('/app/profile/links/'.$link->ulid)->assertSessionHasNoErrors()],
    'changed in the list' => [fn ($link) => $this->put('/app/profile/links/'.$link->ulid, ['type' => 'orcid', 'value' => OTHER_ORCID, 'visibility' => 'public'])->assertSessionHasNoErrors()],
    'another iD proven' => [function () {
        ($this->connect)($this->user, OTHER_ORCID)->assertSessionHas('success');
        expect(VerificationClaim::query()->approvedNow()->count())->toBe(1);
        $this->delete('/app/orcid', ['keep' => false]);
    }],
    'revoked by staff' => [fn () => $this->actingAs(staff('verification_officer'))->post('/admin/verification/claims/'.VerificationClaim::query()->sole()->ulid.'/revoke', ['reason_code' => 'complaint_upheld', 'public_reason' => 'The iD belongs to someone else.'])->assertSessionHasNoErrors()],
    'account deleted' => [fn () => app(ProfilesPersonalData::class)->anonymise($this->user->id)],
]);

it('lets a member disconnect while ORCID is off, but not someone without a connection', function () {
    ($this->connect)($this->user);
    settings()->set(['features.orcid' => false]);
    $this->delete('/app/orcid', ['keep' => true])->assertSessionHas('success');
    $this->delete('/app/orcid', ['keep' => true])->assertNotFound();
});

it('is managed next to Google under Security, after the password', function () {
    $orcid = fn () => $this->actingAs($this->user)->get('/app/settings/account')->assertOk()->inertiaProps('methods.orcid');
    expect($orcid())->toBe(['enabled' => true, 'connected_at' => null, 'id' => null]);
    ($this->type)($this->user); // typed is not proven
    expect($orcid()['connected_at'])->toBeNull();
    ($this->connect)($this->user);
    expect($orcid())->toBe(['enabled' => true, 'connected_at' => now()->isoFormat('D MMMM YYYY'), 'id' => PROVEN_ORCID]);

    $this->withSession(['auth.password_confirmed_at' => 0]);
    $this->post('/app/orcid/connect')->assertRedirect('/user/confirm-password');
    $this->delete('/app/orcid', ['keep' => false])->assertRedirect('/user/confirm-password');
    expect(($this->linkOf)($this->user)->status)->toBe('verified');
});
