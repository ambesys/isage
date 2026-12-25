<?php

use Modules\Membership\Actions\IssueMembership;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Models\CertificateTemplate;
use Modules\Membership\Models\MembershipNumberFormat;
use Modules\Platform\Models\AuditLog;

it('lets membership staff suspend a membership with a reason', function () {
    $membership = membershipOf(issuedMember());
    $admin = staff('membership_admin');

    $this->actingAs($admin)->put("/admin/memberships/{$membership->ulid}/status", ['status' => 'suspended', 'reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($admin)->put("/admin/memberships/{$membership->ulid}/status", ['status' => 'suspended', 'reason' => 'Misuse of certificate'])->assertSessionHasNoErrors();

    expect($membership->fresh()->status)->toBe(MembershipStatus::Suspended)
        ->and($membership->history()->value('reason_text'))->toBe('Misuse of certificate');
});

it('blocks lifecycle changes without the permission and hides admin from members', function () {
    $membership = membershipOf(issuedMember());

    $this->actingAs(staff('verification_officer'))->put("/admin/memberships/{$membership->ulid}/status", ['status' => 'suspended', 'reason' => 'Nope nope'])->assertForbidden();
    $this->actingAs(member())->get('/admin/memberships')->assertNotFound();
});

it('stops staff from changing their own membership', function () {
    $admin = staff('membership_admin');
    app(IssueMembership::class)->forUser($admin);

    $this->actingAs($admin)->put('/admin/memberships/'.membershipOf($admin)->ulid.'/status', ['status' => 'suspended', 'reason' => 'Self test'])
        ->assertSessionHasErrors('status');
});

it('revokes a single certificate', function () {
    $membership = membershipOf(issuedMember());
    $certificate = $membership->currentCertificate()->firstOrFail();

    $this->actingAs(staff('membership_admin'))->post("/admin/certificates/{$certificate->ulid}/revoke", ['reason' => 'Printed with wrong name'])->assertSessionHasNoErrors();

    expect($certificate->fresh()->status->value)->toBe('revoked')
        ->and(AuditLog::query()->where('action', 'certificate.revoked')->exists())->toBeTrue();
    $this->get("/verify/{$membership->membership_number}?c={$certificate->ulid}")->assertSee('This certificate has been revoked.');
});

it('changes the number format with validation and keeps versions', function () {
    $admin = staff('platform_admin');

    $this->actingAs($admin)->post('/admin/membership-formats', ['pattern' => '{PREFIX}-{CODE}-{SEQ:6}', 'scope' => 'global_year'])->assertSessionHasErrors('pattern');
    $this->actingAs($admin)->post('/admin/membership-formats', ['pattern' => '{PREFIX}/{YYYY}/{CODE}/{SEQ:5}', 'scope' => 'type_year'])->assertSessionHasNoErrors();

    $member = issuedMember();
    expect(membershipOf($member)->membership_number)->toBe('NET/'.now()->format('Y').'/ED/00001')
        ->and(MembershipNumberFormat::query()->where('is_current', true)->value('sequence_scope'))->toBe('type_year');

    $this->actingAs(staff('membership_admin'))->post('/admin/membership-formats', ['pattern' => '{PREFIX}-{CODE}-{YYYY}-{SEQ:6}', 'scope' => 'global_year'])->assertForbidden();
});

it('versions certificate templates and enforces the disclaimer and wording rules', function () {
    $admin = staff('platform_admin');
    $template = CertificateTemplate::query()->where('holder_type', 'individual')->firstOrFail();
    $valid = ['name' => 'New design', 'body_text' => '{member_name} is a member of {brand}.', 'disclaimer_text' => $template->disclaimer_text];

    $this->actingAs($admin)->put("/admin/certificate-templates/{$template->ulid}", ['disclaimer_text' => 'Too short {brand}'] + $valid)->assertSessionHasErrors('disclaimer_text');
    $this->actingAs($admin)->put("/admin/certificate-templates/{$template->ulid}", ['body_text' => '{member_name} is certified by {brand}.'] + $valid)->assertSessionHasErrors('body_text');
    $this->actingAs($admin)->put("/admin/certificate-templates/{$template->ulid}", ['body_text' => 'Hello {password}'] + $valid)->assertSessionHasErrors('body_text');
    $this->actingAs($admin)->put("/admin/certificate-templates/{$template->ulid}", $valid)->assertSessionHasNoErrors();

    expect($template->fresh()->version)->toBe(2);

    $member = issuedMember();
    // The member's certificate (made with v2 now) is current; an older one would be flagged as outdated.
    $this->actingAs($member)->get('/app/membership')->assertInertia(fn ($p) => $p->where('membership.certificate.outdated', false));
    $template->fresh()->forceFill(['version' => 3])->save();
    $this->actingAs($member)->get('/app/membership')->assertInertia(fn ($p) => $p->where('membership.certificate.outdated', true));
});

it('previews a template as a PDF', function () {
    $template = CertificateTemplate::query()->firstOrFail();

    $response = $this->actingAs(staff('platform_admin'))->get("/admin/certificate-templates/{$template->ulid}/preview")->assertOk();
    expect($response->headers->get('content-type'))->toBe('application/pdf')
        ->and($response->getContent())->toStartWith('%PDF');
});
