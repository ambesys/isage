<?php

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Modules\Membership\Actions\ChangeMembershipStatus;
use Modules\Membership\Actions\IssueMembership;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Jobs\GenerateCertificate;
use Modules\Membership\Models\CertificateVerification;
use Modules\Membership\Services\CertificateRenderer;
use Modules\Membership\Services\VerificationLookup;
use Modules\Platform\Services\PublicIdGenerator;
use Modules\Shared\Enums\PublicIdKind;

beforeEach(fn () => Storage::fake('private_documents'));

it('shows the status but withholds the name by default (D4)', function () {
    $user = issuedMember(['name' => 'Hidden Person']);
    $publicId = membershipOf($user)->public_id;

    $this->get("/verify/{$publicId}")->assertOk()
        ->assertSee('Valid')->assertSee('Educator')->assertSee('Name withheld')
        ->assertDontSee('Hidden Person')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('<meta name="robots" content="noindex,nofollow">', false);
});

it('shows the name when the member allows it', function () {
    $user = issuedMember(['name' => 'Open Person']);
    membershipOf($user)->update(['public_name_on_verify' => true]);

    $this->get('/verify/'.membershipOf($user)->public_id)->assertSee('Open Person');
});

it('shows the printed name for a certificate ID', function () {
    $user = issuedMember(['name' => 'Printed Person']);
    $membership = membershipOf($user);
    $certificate = $membership->currentCertificate()->firstOrFail();

    $this->get(CertificateRenderer::verifyUrl($certificate->public_id))->assertOk()
        ->assertSee('Printed Person')->assertSee('Valid')->assertSee($membership->displayId())->assertSee($certificate->displayId())
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

it('never reveals certificate IDs or the internal ULID on a person\'s page', function () {
    $membership = membershipOf(issuedMember());
    $membership->update(['public_name_on_verify' => true]);
    $certificate = $membership->currentCertificate()->firstOrFail();

    $this->get("/verify/{$membership->public_id}")
        ->assertDontSee($certificate->public_id)->assertDontSee($certificate->displayId())->assertDontSee($certificate->ulid);
});

it('shows only "replaced" for a replaced certificate', function () {
    $user = issuedMember(['name' => 'Moved On']);
    $membership = membershipOf($user);
    $membership->update(['public_name_on_verify' => true]);
    $old = $membership->currentCertificate()->firstOrFail();
    GenerateCertificate::dispatchSync($membership->id, 'test', replace: true);
    $new = $membership->currentCertificate()->firstOrFail();

    $this->get("/verify/{$old->public_id}")->assertOk()->assertSee('Replaced')
        ->assertDontSee('Moved On')->assertDontSee($membership->displayId())->assertDontSee($membership->public_id)
        ->assertDontSee($new->displayId())->assertDontSee($new->public_id);

    $data = $this->getJson("/api/v1/verify?id={$old->public_id}")->json('data');
    expect(array_keys($data))->toEqualCanonicalizing(['found', 'status', 'status_code', 'id', 'id_display', 'kind', 'checked_at']);
});

it('keeps the category printed at issue on the certificate and shows the current one for the person', function () {
    $user = issuedMember();
    $this->actingAs($user)->put('/app/profile/roles', ['roles' => ['phd_scholar'], 'primary' => 'phd_scholar']);
    $membership = membershipOf($user);

    $this->get("/verify/{$membership->public_id}")->assertSee('<dd>Researcher</dd>', false)->assertDontSee('<dd>Educator</dd>', false);
    $this->get('/verify/'.$membership->currentCertificate()->value('public_id'))->assertSee('<dd>Educator</dd>', false);
});

it('reflects suspension, revocation and closure immediately', function (MembershipStatus $to, string $label) {
    $user = issuedMember(['name' => 'Status Person']);
    $membership = membershipOf($user);
    $membership->update(['public_name_on_verify' => true]);
    $admin = staff('membership_admin');
    $action = app(ChangeMembershipStatus::class);

    if ($to === MembershipStatus::Closed) {
        $action->handle($membership, MembershipStatus::Closed, 'account_deleted');
    } else {
        $action->handle($membership, $to, 'decision', 'Reason', $admin->id);
    }

    $response = $this->get("/verify/{$membership->public_id}")->assertSee($label);
    $to === MembershipStatus::Closed ? $response->assertDontSee('Status Person') : $response->assertSee('Status Person');
})->with([
    [MembershipStatus::Suspended, 'Inactive'],
    [MembershipStatus::Revoked, 'Revoked'],
    [MembershipStatus::Closed, 'Closed'],
]);

it('answers unknown and mistyped IDs with the same status code', function () {
    $this->get('/verify/'.app(PublicIdGenerator::class)->generate(PublicIdKind::Person))->assertOk()
        ->assertSee('Nothing found with this ID')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    expect(CertificateVerification::query()->latest('id')->value('result'))->toBe('not_found');

    $this->get('/verify/NET-RS-2026-999999')->assertOk()->assertSee('This is not a valid ID');
    expect(CertificateVerification::query()->latest('id')->value('result'))->toBe('invalid');
});

it('recognises ROR, ORCID and ISSN identifiers', function (string $input, string $message) {
    $this->get('/verify/'.$input)->assertOk()->assertSee($message);
    $this->followingRedirects()->get('/verify?id='.urlencode('https://example.test/'.$input))->assertSee($message);
})->with([
    ['03yrm5c26', 'This looks like a ROR ID'],
    ['0000-0002-1825-0097', 'This looks like an ORCID iD'],
    ['0000-0002-1694-233X', 'This looks like an ORCID iD'],
    ['2434-561X', 'This looks like an ISSN'],
    ['0378-5955', 'This looks like an ISSN'],
]);

it('logs lookups without storing the raw ID or IP', function () {
    $publicId = membershipOf(issuedMember())->public_id;
    $this->get("/verify/{$publicId}");

    $log = CertificateVerification::query()->sole();
    expect($log->lookup_key_hash)->not->toContain($publicId)->toHaveLength(64)
        ->and($log->ip_hash)->not->toBe('127.0.0.1');
});

it('redirects any case, dashes and lookalike letters to the canonical address', function () {
    $membership = membershipOf(issuedMember());
    $id = $membership->public_id;
    $typed = strtr(strtolower($membership->displayId()), ['0' => 'o', '1' => 'l']);

    foreach ([$membership->displayId(), strtolower($id), $typed] as $variant) {
        $this->get('/verify/'.$variant)->assertStatus(301)->assertRedirect("/verify/{$id}");
    }
    $this->get("/verify/{$id}")->assertOk();
    $this->get('/verify?id='.urlencode(' '.$typed.' '))->assertRedirect("/verify/{$id}");
    $this->get('/verify')->assertOk()->assertSee('Verify a membership or certificate');
});

it('states the real ID lengths on the verify form', function () {
    $this->get('/verify')->assertSee(sprintf(
        '%d characters for an organization, %d for a person, %d for a certificate.',
        PublicIdKind::Organization->length(),
        PublicIdKind::Person->length(),
        PublicIdKind::Credential->length(),
    ));
});

it('rate-limits verification lookups per IP', function () {
    foreach (range(1, 30) as $i) {
        $this->get('/verify/TEST'.$i)->assertOk();
    }

    $this->get('/verify/TEST31')->assertStatus(429);
});

it('counts one IPv6 network as one visitor', function () {
    foreach (range(1, 30) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::'.dechex($i)])->get('/verify/TEST'.$i)->assertOk();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2:ffff::1'])->get('/verify/TEST')->assertStatus(429);
    $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:3::1'])->get('/verify/TEST')->assertOk();
});

it('ignores forwarded-address headers sent by the visitor', function () {
    foreach (range(1, 30) as $i) {
        $this->get('/verify/TEST'.$i, ['X-Forwarded-For' => "198.51.100.{$i}", 'CF-Connecting-IP' => "198.51.100.{$i}", 'X-Real-IP' => "198.51.100.{$i}"])->assertOk();
    }

    $this->get('/verify/TEST', ['X-Forwarded-For' => '198.51.100.99', 'CF-Connecting-IP' => '198.51.100.99', 'X-Real-IP' => '198.51.100.99'])->assertStatus(429);
});

it('pauses person and organization lookups site-wide after too many failed ones, but never certificates', function () {
    $membership = membershipOf(issuedMember());
    $certificate = $membership->currentCertificate()->value('public_id');
    $guess = fn (PublicIdKind $kind = PublicIdKind::Person) => '/verify/'.app(PublicIdGenerator::class)->generate($kind);
    RateLimiter::increment('verify-failed-lookups', 3600, VerificationLookup::FAILED_LOOKUPS_PER_HOUR - 1);

    // Successful, mistyped and certificate lookups do not count.
    $this->get("/verify/{$membership->public_id}")->assertOk();
    $this->get('/verify/NOT-AN-ID')->assertOk();
    $this->get($guess(PublicIdKind::Credential))->assertOk();
    $this->get($guess())->assertOk();

    $this->get($guess())->assertStatus(429)->assertHeader('Retry-After');
    $this->get("/verify/{$membership->public_id}")->assertStatus(429);
    $this->getJson("/api/v1/verify?id={$membership->public_id}")->assertStatus(429);
    $this->get("/verify/{$certificate}")->assertOk()->assertSee($membership->displayId());

    $this->travel(61)->minutes();
    $this->get("/verify/{$membership->public_id}")->assertOk();
});

it('serves the same privacy-filtered payload through the API', function () {
    $user = issuedMember(['name' => 'Api Person']);
    $membership = membershipOf($user);
    $certificate = $membership->currentCertificate()->firstOrFail();

    $this->getJson('/api/v1/verify?id='.$membership->displayId())->assertOk()
        ->assertJsonPath('data.found', true)->assertJsonPath('data.status', 'Valid')->assertJsonPath('data.kind', 'person')
        ->assertJsonPath('data.id', $membership->public_id)
        ->assertJsonPath('data.name', null)->assertJsonPath('data.name_withheld', true)
        ->assertJsonMissingPath('data.email');

    $this->getJson('/api/v1/verify?id='.$certificate->public_id)->assertJsonPath('data.kind', 'credential')->assertJsonPath('data.name', 'Api Person');
    $this->getJson('/api/v1/verify?id=NOPE')->assertOk()->assertJsonPath('data.found', false);
    $this->getJson('/api/v1/verify')->assertUnprocessable();
});

it('shows organization names publicly', function () {
    $org = organization(['official_name' => 'Institute of Public Things']);
    $membership = app(IssueMembership::class)->forOrganization($org);

    $this->get("/verify/{$membership->public_id}")->assertSee('Institute of Public Things');
});

it('lets search engines show verify pages of organizations only, never of people or certificates', function () {
    app()->detectEnvironment(fn () => 'production');
    $person = membershipOf(issuedMember());
    $organization = app(IssueMembership::class)->forOrganization(organization());
    $pages = ['person' => $person->public_id, 'certificate' => $person->certificates()->firstOrFail()->public_id, 'organization' => $organization->public_id];

    foreach ([[true, false], [false, true], [true, true]] as [$site, $verify]) {
        settings()->set(['seo.allow_indexing' => $site, 'seo.index_verify_pages' => $verify]);
        foreach ($pages as $kind => $id) {
            $response = $this->get("/verify/{$id}")->assertOk();
            $kind === 'organization' && $site && $verify
                ? $response->assertHeaderMissing('X-Robots-Tag')->assertSee('content="index,follow"', false)
                : $response->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('content="noindex,nofollow"', false);
        }
    }
});
