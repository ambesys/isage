<?php

use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Modules\Membership\Actions\ChangeMembershipStatus;
use Modules\Membership\Actions\IssueMembership;
use Modules\Membership\Enums\CertificateStatus;
use Modules\Membership\Enums\HolderType;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Jobs\GenerateCertificate;
use Modules\Membership\Models\CertificateTemplate;
use Modules\Membership\Models\MembershipCertificate;
use Modules\Membership\Services\CertificateName;
use Modules\Membership\Services\CertificateRenderer;
use Modules\Notifications\Notifications\PlatformNotice;

beforeEach(fn () => Storage::fake('private_documents'));

it('generates a PDF certificate on the private disk with a QR to the verify URL', function () {
    Notification::fake();
    $user = issuedMember(['name' => 'Ada Lovelace']);
    $membership = membershipOf($user);
    $certificate = $membership->currentCertificate()->firstOrFail();

    $pdf = Storage::disk('private_documents')->get($certificate->pdf_path);
    expect($pdf)->toStartWith('%PDF')
        ->and($certificate->pdf_sha256)->toBe(hash('sha256', $pdf))
        ->and($certificate->pdf_path)->toBe("certificates/{$certificate->ulid}.pdf")
        ->and($certificate->name_on_certificate)->toBe('Ada Lovelace')
        ->and($certificate->category_on_certificate)->toBe('Educator')
        ->and($certificate->status)->toBe(CertificateStatus::Valid);

    Notification::assertSentTo($user, PlatformNotice::class, fn ($n) => $n->type() === 'certificate_ready');
});

it('renders the brand from the database, the QR SVG and the mandatory disclaimer', function () {
    settings()->set(['brand.name' => 'Open Scholars Test Brand']);
    $user = issuedMember();
    $certificate = membershipOf($user)->currentCertificate()->firstOrFail();

    $html = view('membership::certificate.pdf', [
        'brandName' => brand('name'), 'primary' => '#1F4E79', 'accent' => '#8A5A00', 'logo' => null, 'name' => 'X', 'number' => 'N',
        'category' => 'C', 'holderLabel' => 'Member', 'issued' => 'today', 'certificateId' => $certificate->ulid, 'statusAtIssue' => 'Active',
        'body' => 'b', 'disclaimer' => strtr(CertificateTemplate::activeFor(HolderType::Individual)->disclaimer_text, ['{brand}' => brand('name'), '{verify_url}' => 'u']),
        'verifyUrl' => 'u', 'qr' => 'data:image/svg+xml;base64,x',
    ])->render();

    expect($html)->toContain('Open Scholars Test Brand')
        ->toContain('It is not an academic degree, licence, accreditation')
        ->not->toContain('certified');

    $svg = app(CertificateRenderer::class)->qrSvg('https://example.test/verify/NET-1?c=ABC');
    expect($svg)->toContain('<svg');
});

it('supersedes the previous certificate when a new one is generated', function () {
    $user = issuedMember();
    $membership = membershipOf($user);
    $first = $membership->currentCertificate()->firstOrFail();

    GenerateCertificate::dispatchSync($membership->id, 'test');

    expect($first->fresh()->status)->toBe(CertificateStatus::Superseded)
        ->and(MembershipCertificate::query()->where('membership_id', $membership->id)->where('status', 'valid')->count())->toBe(1);
});

it('revokes certificates when the membership is revoked', function () {
    $user = issuedMember();
    app(ChangeMembershipStatus::class)->handle(membershipOf($user), MembershipStatus::Revoked, 'serious_breach', 'Fraud', staff()->id);

    expect(MembershipCertificate::query()->where('status', 'valid')->count())->toBe(0)
        ->and(MembershipCertificate::query()->value('revoke_reason'))->toBe('membership_revoked');
});

it('waits for a Latin-script name before printing names the PDF engine cannot shape', function () {
    $user = issuedMember(['name' => 'अदिति शर्मा']);
    $membership = membershipOf($user);

    expect(MembershipCertificate::query()->count())->toBe(0)
        ->and(CertificateName::printable('Zoë Ørsted-Ñúñez'))->toBeTrue()
        ->and(CertificateName::printable('Дмитрий'))->toBeTrue()
        ->and(CertificateName::printable('李华'))->toBeFalse();

    $this->actingAs($user)->get('/app/membership')->assertInertia(fn ($p) => $p->where('membership.needs_printable_name', true));

    $this->actingAs($user)->put("/app/membership/{$membership->ulid}", ['public_name_on_verify' => false, 'certificate_name_latin' => 'अदिति'])
        ->assertSessionHasErrors('certificate_name_latin');
    $this->actingAs($user)->put("/app/membership/{$membership->ulid}", ['public_name_on_verify' => false, 'certificate_name_latin' => 'Aditi Sharma'])
        ->assertSessionHasNoErrors();

    expect(MembershipCertificate::query()->sole()->name_on_certificate)->toBe('Aditi Sharma');
});

it('lets only the owner download the certificate', function () {
    $user = issuedMember();
    $certificate = membershipOf($user)->currentCertificate()->firstOrFail();
    $url = "/app/membership/certificates/{$certificate->ulid}/download";

    $this->actingAs($user)->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs(member())->get($url)->assertNotFound();
    auth()->logout();
    $this->get($url)->assertRedirect('/login');
});

it('stops serving superseded certificates', function () {
    $user = issuedMember();
    $membership = membershipOf($user);
    $old = $membership->currentCertificate()->firstOrFail();
    GenerateCertificate::dispatchSync($membership->id);

    $this->actingAs($user)->get("/app/membership/certificates/{$old->ulid}/download")->assertNotFound();
});

it('creates a 7-day signed share link that stops working when the certificate is replaced', function () {
    $user = issuedMember();
    $membership = membershipOf($user);
    $certificate = $membership->currentCertificate()->firstOrFail();

    $this->actingAs($user)->post("/app/membership/certificates/{$certificate->ulid}/share")->assertSessionHas('share_url');
    $url = session('share_url');
    auth()->logout();

    $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get("/certificates/{$certificate->ulid}/shared")->assertForbidden(); // unsigned

    $this->travel(8)->days();
    $this->get($url)->assertForbidden();
    $this->travelBack();

    GenerateCertificate::dispatchSync($membership->id);
    $this->get(URL::temporarySignedRoute('certificates.shared', now()->addDay(), ['certificate' => $certificate->ulid]))->assertNotFound();
});

it('rate-limits member-requested regeneration', function () {
    settings()->set(['membership.certificate_regenerations_per_30_days' => 2]);
    $user = issuedMember();
    $membership = membershipOf($user);

    $this->actingAs($user)->post("/app/membership/{$membership->ulid}/regenerate")->assertSessionHasNoErrors();
    $this->actingAs($user)->post("/app/membership/{$membership->ulid}/regenerate")->assertSessionHasNoErrors();
    $this->actingAs($user)->post("/app/membership/{$membership->ulid}/regenerate")->assertSessionHasErrors('certificate');

    expect(MembershipCertificate::query()->where('membership_id', $membership->id)->count())->toBe(3);
});

it('does not let another member change someone else\'s membership', function () {
    $membership = membershipOf(issuedMember());

    $this->actingAs(member())->put("/app/membership/{$membership->ulid}", ['public_name_on_verify' => true])->assertNotFound();
    $this->actingAs(member())->post("/app/membership/{$membership->ulid}/regenerate")->assertNotFound();
});

it('shows the organization membership only to its representatives', function () {
    $owner = member();
    $org = organization([], $owner);
    app(IssueMembership::class)->forOrganization($org);

    $this->actingAs($owner)->get("/app/org/{$org->ulid}/membership")->assertOk()
        ->assertInertia(fn ($p) => $p->component('App/Membership/Show')->where('membership.code', 'UN')->where('manage', true));
    $this->actingAs(member())->get("/app/org/{$org->ulid}/membership")->assertNotFound();
});
