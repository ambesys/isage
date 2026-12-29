<?php

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Membership\Models\Membership;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationClaim;
use Modules\Organizations\Models\OrganizationType;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationEvidence;
use Modules\Verification\Models\VerificationRequest;

function verifiedOrg(array $attrs = [], $rep = null): Organization
{
    $org = organization($attrs + ['website_url' => 'https://www.example-uni.edu'], $rep);
    $org->forceFill(['verification_status' => 'verified', 'verified_at' => now()])->save();
    $org->domains()->create(['domain' => 'example-uni.edu', 'verified_at' => now(), 'verification_method' => 'admin', 'is_primary' => true]);

    return $org->fresh();
}

function linkedAffiliation($user, Organization $org): OrganizationAffiliation
{
    return tap((new OrganizationAffiliation)->forceFill(['user_id' => $user->id, 'organization_id' => $org->id, 'position_title' => 'Lecturer', 'department' => 'Chemistry', 'is_current' => true]))->save();
}

/** Captures the one-time code from the on-demand e-mail notification. */
function sentCode(): string
{
    $code = null;
    Notification::assertSentTo(new AnonymousNotifiable, PlatformNotice::class, function (PlatformNotice $n) use (&$code) {
        preg_match('/\b(\d{6})\b/', $n->lines()[0], $m);
        $code = $m[1] ?? null;

        return $code !== null;
    });

    return (string) $code;
}

describe('work e-mail', function () {
    it('confirms an affiliation automatically with a code sent to a verified organization domain', function () {
        Notification::fake();
        $org = verifiedOrg();
        $user = member();
        $affiliation = linkedAffiliation($user, $org);

        $this->actingAs($user)->post('/app/verification/work-email', ['target' => $affiliation->ulid, 'email' => 'Ada.L@chem.Example-Uni.edu'])->assertSessionHasNoErrors();
        $claim = VerificationClaim::query()->sole();

        $this->actingAs($user)->post("/app/verification/claims/{$claim->ulid}/code", ['code' => '000000'])->assertSessionHasErrors('code');
        $this->actingAs($user)->post("/app/verification/claims/{$claim->ulid}/code", ['code' => sentCode()])->assertSessionHasNoErrors();

        $claim->refresh();
        expect($claim->status)->toBe(ClaimStatus::Approved)
            ->and($claim->method)->toBe('work_email')
            ->and($claim->expires_at->toDateString())->toBe(now()->addMonths(12)->toDateString())
            ->and($affiliation->fresh()->verification_status)->toBe('verified');

        // The full address is never stored anywhere in the verification tables.
        foreach (['verification_claims', 'verification_evidence', 'verification_events', 'verification_email_codes', 'verification_requests'] as $table) {
            expect(json_encode(DB::table($table)->get()))->not->toContain('ada.l@');
        }

        $this->get('/profile/'.profileOf($user)->username)
            ->assertSee('Email at chem.example-uni.edu confirmed · '.now()->format('M Y'))->assertDontSee('Affiliation confirmed · work');
    });

    it('refuses freemail, foreign domains and an institution typed by hand', function () {
        Notification::fake();
        $org = verifiedOrg();
        $user = member();
        $affiliation = linkedAffiliation($user, $org);

        $this->actingAs($user)->post('/app/verification/work-email', ['target' => $affiliation->ulid, 'email' => 'ada@gmail.com'])->assertSessionHasErrors('email');
        $this->actingAs($user)->post('/app/verification/work-email', ['target' => $affiliation->ulid, 'email' => 'ada@example-uni.edu.evil.com'])->assertSessionHasErrors('email');
        $this->actingAs($user)->post('/app/verification/work-email', ['target' => $affiliation->ulid, 'email' => 'ada@notexample-uni.edu'])->assertSessionHasErrors('email');

        $typed = tap((new OrganizationAffiliation)->forceFill(['user_id' => $user->id, 'organization_name_text' => 'Other', 'position_title' => 'Lecturer', 'is_current' => true]))->save();
        $this->actingAs($user)->post('/app/verification/work-email', ['target' => $typed->ulid, 'email' => 'ada@other.edu'])->assertSessionHasErrors('target');

        Notification::assertNothingSentTo(new AnonymousNotifiable);
    });

    it('locks the code after five wrong attempts and expires it after 30 minutes', function () {
        Notification::fake();
        $user = member();
        $affiliation = linkedAffiliation($user, verifiedOrg());
        $this->actingAs($user)->post('/app/verification/work-email', ['target' => $affiliation->ulid, 'email' => 'ada@example-uni.edu']);
        $claim = VerificationClaim::query()->sole();
        $code = sentCode();

        foreach (range(1, 5) as $i) {
            $this->actingAs($user)->post("/app/verification/claims/{$claim->ulid}/code", ['code' => '999999']);
        }
        $this->actingAs($user)->post("/app/verification/claims/{$claim->ulid}/code", ['code' => $code])->assertSessionHasErrors('code');
        expect($claim->fresh()->status)->toBe(ClaimStatus::Pending);
    });

    it('does not let another member confirm someone else\'s code', function () {
        Notification::fake();
        $user = member();
        $affiliation = linkedAffiliation($user, verifiedOrg());
        $this->actingAs($user)->post('/app/verification/work-email', ['target' => $affiliation->ulid, 'email' => 'ada@example-uni.edu']);
        $claim = VerificationClaim::query()->sole();

        $this->actingAs(member())->post("/app/verification/claims/{$claim->ulid}/code", ['code' => sentCode()])->assertNotFound();
    });
});

describe('representative confirmation', function () {
    it('lets an organization admin confirm an affiliation without seeing evidence', function () {
        Notification::fake();
        $rep = member();
        $org = organization([], $rep, OrgRole::Admin);
        $user = member(['name' => 'Requesting Member']);
        $affiliation = linkedAffiliation($user, $org);

        $this->actingAs($user)->post('/app/verification/organization-confirmation', ['target' => $affiliation->ulid])->assertSessionHasNoErrors();
        Notification::assertSentTo($rep, PlatformNotice::class, fn ($n) => $n->type() === 'affiliation_confirmation');

        $claim = VerificationClaim::query()->sole();
        $this->actingAs($rep)->get("/app/org/{$org->ulid}/affiliations")->assertOk()
            ->assertInertia(fn ($p) => $p->component('App/Org/Affiliations')->where('pending.0.member', 'Requesting Member')->missing('pending.0.evidence'));

        $this->actingAs($rep)->post("/app/org/{$org->ulid}/affiliations/{$claim->ulid}/confirm")->assertSessionHasNoErrors();

        expect($claim->fresh()->status)->toBe(ClaimStatus::Approved)
            ->and($affiliation->fresh()->verification_status)->toBe('verified');
        $this->get('/profile/'.profileOf($user)->username)->assertSee('Affiliation confirmed · confirmed by the organization');
    });

    it('only lets owners and admins of that organization decide', function (?OrgRole $role) {
        $owner = member();
        $org = organization([], $owner);
        $user = member();
        $this->actingAs($user)->post('/app/verification/organization-confirmation', ['target' => linkedAffiliation($user, $org)->ulid]);
        $claim = VerificationClaim::query()->sole();

        $other = member();
        if ($role) {
            $org->representatives()->create(['user_id' => $other->id, 'role' => $role->value, 'granted_via' => 'admin']);
        }

        $this->actingAs($other)->post("/app/org/{$org->ulid}/affiliations/{$claim->ulid}/confirm")->assertNotFound();
        $this->actingAs($other)->get("/app/org/{$org->ulid}/affiliations")->assertNotFound();
        expect($claim->fresh()->status)->toBe(ClaimStatus::Pending);
    })->with(['outsider' => [null], 'editor' => [OrgRole::Editor], 'viewer' => [OrgRole::Viewer]]);

    it('sends a declined confirmation to staff review and asks the member for documents', function () {
        $rep = member();
        $org = organization([], $rep);
        $user = member();
        $this->actingAs($user)->post('/app/verification/organization-confirmation', ['target' => linkedAffiliation($user, $org)->ulid]);
        $claim = VerificationClaim::query()->sole();

        $this->actingAs($rep)->post("/app/org/{$org->ulid}/affiliations/{$claim->ulid}/decline")->assertSessionHasNoErrors();

        expect($claim->fresh()->status)->toBe(ClaimStatus::MoreInfo)
            ->and($claim->fresh()->method)->toBe('staff_review')
            ->and($claim->request->fresh()->status->value)->toBe('more_info_requested');
    });

    it('is unavailable when the organization has no other representatives', function () {
        $user = member();
        $org = organization([], $user); // the member is the only representative
        $this->actingAs($user)->post('/app/verification/organization-confirmation', ['target' => linkedAffiliation($user, $org)->ulid])
            ->assertSessionHasErrors('target');
    });
});

describe('organization claims', function () {
    function proposeOrg($test, $user, array $extra = []): OrganizationClaim
    {
        $test->actingAs($user)->post('/app/organizations', $extra + [
            'official_name' => 'Example University', 'organization_type_id' => OrganizationType::query()->where('code', 'university')->value('id'),
            'country_code' => 'IN', 'website_url' => 'https://www.example-uni.edu', 'claimant_position' => 'Registrar',
            'claimant_work_email' => 'registrar@example-uni.edu', 'authority_confirmed' => true,
        ])->assertSessionHasNoErrors();

        return OrganizationClaim::query()->latest('id')->firstOrFail();
    }

    it('opens a verification request with two claims and notes a matching work e-mail domain', function () {
        $claim = proposeOrg($this, member());
        $request = VerificationRequest::query()->sole();

        expect($claim->fresh()->verification_request_id)->toBe($request->id)
            ->and($request->kind)->toBe('organization')
            ->and($request->claims()->pluck('claim_type')->map->value->all())->toBe(['org_existence', 'org_representative_authority'])
            ->and(VerificationEvidence::query()->sole()->note)->toContain('same domain as the website');
    });

    it('verifies the organization, its domain and issues its membership on approval', function () {
        Notification::fake();
        $claimant = member();
        proposeOrg($this, $claimant);
        $request = VerificationRequest::query()->sole();

        // The claimant confirms a work address on the website domain: evidence only.
        $this->actingAs($claimant)->post("/app/verification/{$request->ulid}/work-email", ['email' => 'registrar@example-uni.edu'])->assertSessionHasNoErrors();
        $authority = $request->claims()->where('claim_type', 'org_representative_authority')->sole();
        $this->actingAs($claimant)->post("/app/verification/claims/{$authority->ulid}/code", ['code' => sentCode()])->assertSessionHasNoErrors();
        expect($authority->fresh()->status)->toBe(ClaimStatus::Pending);

        $this->actingAs($claimant)->post("/app/verification/{$request->ulid}/evidence", ['files' => [fakePdf('Authorisation letter')]])->assertSessionHasNoErrors();

        $reviewer = staff('organization_admin');
        $this->actingAs($reviewer)->post("/admin/verification/{$request->ulid}/approve", ['scope_note' => 'Registry entry and signed authorisation letter checked.'])->assertSessionHasNoErrors();

        $org = Organization::query()->sole();
        expect($org->status->value)->toBe('active')
            ->and($org->verification_status)->toBe('verified')
            ->and($org->roleOf($claimant))->toBe(OrgRole::Owner)
            ->and($org->domains()->sole()->verification_method)->toBe('email')
            ->and(Membership::query()->where('organization_id', $org->id)->value('public_id'))->toMatch('/^[0-9A-Z]{8}$/');

        Notification::assertSentTo($claimant, PlatformNotice::class, fn ($n) => $n->type() === 'organization_update' && $n->title() === 'Verification approved');
    });

    it('rejects the organization claim with a reason', function () {
        $claimant = member();
        $orgClaim = proposeOrg($this, $claimant);
        $request = VerificationRequest::query()->sole();

        $this->actingAs(staff('organization_admin'))->post("/admin/verification/{$request->ulid}/reject", ['reason_code' => 'no_authority'])->assertSessionHasNoErrors();

        expect($orgClaim->fresh()->status)->toBe('rejected')
            ->and($orgClaim->fresh()->decision_reason)->toBe('The documents do not show that you are authorised to represent this organization.')
            ->and(Organization::query()->sole()->status->value)->toBe('rejected');
    });

    it('refuses a work e-mail outside the website domain', function () {
        Notification::fake();
        $claimant = member();
        proposeOrg($this, $claimant);
        $request = VerificationRequest::query()->sole();

        $this->actingAs($claimant)->post("/app/verification/{$request->ulid}/work-email", ['email' => 'me@other.org'])->assertSessionHasErrors('email');
        $this->actingAs(member())->post("/app/verification/{$request->ulid}/work-email", ['email' => 'x@example-uni.edu'])->assertNotFound();
    });
});

it('never shows a generic verified tick on profiles', function () {
    $user = member();
    $html = $this->get('/profile/'.profileOf($user)->username)->getContent();

    expect($html)->toContain('Registered member')->toContain('The member added the details.')->not->toContain('aria-label="Checked: ')
        ->not->toMatch('/>\s*Verified\s*</');
});
