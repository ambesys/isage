<?php

use Illuminate\Support\Facades\Storage;
use Modules\Membership\Actions\ChangeMembershipStatus;
use Modules\Membership\Actions\IssueMembership;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Jobs\GenerateCertificate;
use Modules\Membership\Models\CertificateVerification;
use Modules\Membership\Services\CertificateRenderer;
use Modules\Membership\Services\NumberFormats;

beforeEach(fn () => Storage::fake('private_documents'));

it('shows the status but withholds the name by default (D4)', function () {
    $user = issuedMember(['name' => 'Hidden Person']);
    $number = membershipOf($user)->membership_number;

    $this->get("/verify/{$number}")->assertOk()
        ->assertSee('Valid')->assertSee('Educator')->assertSee('Name withheld by the member')
        ->assertDontSee('Hidden Person')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('<meta name="robots" content="noindex,nofollow">', false);
});

it('shows the name when the member allows it', function () {
    $user = issuedMember(['name' => 'Open Person']);
    membershipOf($user)->update(['public_name_on_verify' => true]);

    $this->get('/verify/'.membershipOf($user)->membership_number)->assertSee('Open Person');
});

it('shows the printed name to visitors arriving through the certificate QR', function () {
    $user = issuedMember(['name' => 'Qr Person']);
    $membership = membershipOf($user);
    $certificate = $membership->currentCertificate()->firstOrFail();

    $this->get("/verify/{$membership->membership_number}?c={$certificate->ulid}")->assertSee('Qr Person');
    expect(CertificateVerification::query()->latest('id')->value('via'))->toBe('qr');
});

it('does not reveal the name for a certificate id from another membership', function () {
    $victim = issuedMember(['name' => 'Victim Name']);
    $attacker = issuedMember();
    $foreignCertificate = membershipOf($attacker)->currentCertificate()->firstOrFail();

    $this->get('/verify/'.membershipOf($victim)->membership_number.'?c='.$foreignCertificate->ulid)
        ->assertDontSee('Victim Name')->assertSee('Name withheld');
});

it('marks replaced certificates', function () {
    $user = issuedMember();
    $membership = membershipOf($user);
    $old = $membership->currentCertificate()->firstOrFail();
    GenerateCertificate::dispatchSync($membership->id);

    $this->get("/verify/{$membership->membership_number}?c={$old->ulid}")
        ->assertSee('This certificate has been replaced by a newer one; the membership is valid.');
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

    $response = $this->get("/verify/{$membership->membership_number}")->assertSee($label);
    $to === MembershipStatus::Closed ? $response->assertDontSee('Status Person') : $response->assertSee('Status Person');
})->with([
    [MembershipStatus::Suspended, 'Inactive'],
    [MembershipStatus::Revoked, 'Revoked'],
    [MembershipStatus::Closed, 'Closed'],
]);

it('answers unknown numbers with the same page and status code', function () {
    $this->get('/verify/NET-RS-2026-999999')->assertOk()
        ->assertSee('No membership found with this number')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    expect(CertificateVerification::query()->latest('id')->value('result'))->toBe('not_found');
});

it('logs lookups without storing the raw number or IP', function () {
    $number = membershipOf(issuedMember())->membership_number;
    $this->get("/verify/{$number}");

    $log = CertificateVerification::query()->sole();
    expect($log->lookup_key_hash)->not->toContain($number)->toHaveLength(64)
        ->and($log->ip_hash)->not->toBe('127.0.0.1');
});

it('normalises input from the lookup form', function () {
    $number = membershipOf(issuedMember())->membership_number;

    $this->get('/verify?number='.urlencode(' '.strtolower($number).' '))->assertRedirect("/verify/{$number}");
    $this->get('/verify')->assertOk()->assertSee('Verify a membership');
});

it('rate-limits verification lookups per IP', function () {
    foreach (range(1, 30) as $i) {
        $this->get('/verify/NET-RS-2026-'.str_pad((string) $i, 6, '0', STR_PAD_LEFT))->assertOk();
    }

    $this->get('/verify/NET-RS-2026-000031')->assertStatus(429);
});

it('serves the same privacy-filtered payload through the API', function () {
    $user = issuedMember(['name' => 'Api Person']);
    $membership = membershipOf($user);
    $certificate = $membership->currentCertificate()->firstOrFail();

    $this->getJson('/api/v1/memberships/verify?number='.$membership->membership_number)->assertOk()
        ->assertJsonPath('data.found', true)->assertJsonPath('data.status', 'Valid')
        ->assertJsonPath('data.name', null)->assertJsonPath('data.name_withheld', true)
        ->assertJsonMissingPath('data.email');

    $this->getJson("/api/v1/memberships/verify?number={$membership->membership_number}&c={$certificate->ulid}")
        ->assertJsonPath('data.name', 'Api Person');

    $this->getJson('/api/v1/memberships/verify?number=NOPE')->assertOk()->assertJsonPath('data.found', false);
    $this->getJson('/api/v1/memberships/verify')->assertUnprocessable();
});

it('shows organization names publicly', function () {
    $org = organization(['official_name' => 'Institute of Public Things']);
    $membership = app(IssueMembership::class)->forOrganization($org);

    $this->get("/verify/{$membership->membership_number}")->assertSee('Institute of Public Things');
});

it('verifies numbers that contain slashes from a custom format', function () {
    settings()->set(['membership.prefix' => 'NET']);
    app(NumberFormats::class)->createVersion('NET', '{PREFIX}/{YYYY}/{CODE}/{SEQ:5}', 'global_year');
    $user = issuedMember(['name' => 'Slash Person']);
    $membership = membershipOf($user);
    $certificate = $membership->currentCertificate()->firstOrFail();

    expect($membership->membership_number)->toContain('/');
    $this->get(CertificateRenderer::verifyUrl($membership->membership_number, $certificate->ulid))
        ->assertOk()->assertSee('Slash Person')->assertSee($membership->membership_number);
});
