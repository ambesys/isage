<?php

use Modules\Membership\Actions\IssueMembership;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Models\CertificateTemplate;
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
    $this->get("/verify/{$certificate->public_id}")->assertSee('This certificate has been revoked.');
});

it('finds members by ID with or without dashes, and by certificate ID', function () {
    $membership = membershipOf(issuedMember());
    issuedMember();
    $certificate = $membership->currentCertificate()->firstOrFail();
    $admin = staff('membership_admin');

    foreach ([$membership->displayId(), strtolower($membership->public_id), $certificate->displayId()] as $q) {
        $this->actingAs($admin)->get('/admin/members?q='.$q)
            ->assertInertia(fn ($p) => $p->has('members.data', 1)->where('members.data.0.membership.public_id', $membership->displayId()));
    }
});

it('lets staff rebuild a certificate with the same ID or replace it with a new one', function () {
    $membership = membershipOf(issuedMember());
    $first = $membership->currentCertificate()->firstOrFail();
    $admin = staff('membership_admin');

    $this->actingAs($admin)->post("/admin/memberships/{$membership->ulid}/certificate")->assertSessionHasNoErrors();
    expect($membership->currentCertificate()->firstOrFail()->public_id)->toBe($first->public_id);

    $this->actingAs($admin)->post("/admin/memberships/{$membership->ulid}/certificate", ['replace' => true])->assertSessionHasNoErrors();
    expect($membership->currentCertificate()->firstOrFail()->public_id)->not->toBe($first->public_id)
        ->and($first->fresh()->status->value)->toBe('superseded');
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
    // A certificate made before the change is made again when the member opens it.
    $certificate = membershipOf($member)->currentCertificate()->firstOrFail();
    $template->fresh()->forceFill(['version' => 3, 'body_text' => '{member_name} belongs to {brand}.'])->save();
    $this->actingAs($member)->get("/app/membership/certificates/{$certificate->ulid}/download")->assertOk();
    expect($certificate->fresh())->template_version->toBe(3)->revision->toBe(2);
});

it('previews a template as a PDF', function () {
    $template = CertificateTemplate::query()->firstOrFail();

    $response = $this->actingAs(staff('platform_admin'))->get("/admin/certificate-templates/{$template->ulid}/preview")->assertOk();
    expect($response->headers->get('content-type'))->toBe('application/pdf')
        ->and($response->getContent())->toStartWith('%PDF');
});

it('shows a membership on the member page and sends old links there', function () {
    $user = issuedMember();
    $membership = membershipOf($user);
    $this->actingAs(staff('membership_admin'));

    $this->get("/admin/memberships/{$membership->ulid}")->assertRedirect(route('admin.members.show', $user).'#membership');
    $this->get("/admin/members/{$user->ulid}")->assertInertia(fn ($p) => $p
        ->where('membership.membership.ulid', $membership->ulid)->has('membership.certificates', 1)->where('membership.can.lifecycle', true));
    $this->get('/admin/memberships')->assertInertia(fn ($p) => $p->has('memberships.data', 0));
    $this->get('/admin/members?membership=active')->assertInertia(fn ($p) => $p->has('members.data', 1));
    $this->get('/admin/members?membership=revoked')->assertInertia(fn ($p) => $p->has('members.data', 0));
});

it('keeps organization memberships in their own list and page', function () {
    $membership = app(IssueMembership::class)->forOrganization(organization([], member()));
    issuedMember();
    $this->actingAs(staff('membership_admin'));

    $this->get('/admin/memberships')->assertInertia(fn ($p) => $p->has('memberships.data', 1)->where('memberships.data.0.ulid', $membership->ulid));
    $this->get("/admin/memberships/{$membership->ulid}")->assertOk()->assertInertia(fn ($p) => $p
        ->component('Admin/Memberships/Show')->where('details.membership.ulid', $membership->ulid)->where('details.can.lifecycle', true));
});
