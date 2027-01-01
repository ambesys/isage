<?php

use Modules\Identity\Models\User;
use Modules\Membership\Models\Membership;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationClaim;
use Modules\Organizations\Ror\OrganizationFromRor;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Verification\Models\VerificationRequest;

const CLAIM_ROR = 'https://ror.org/042nb2s44';

beforeEach(function () {
    rorTestRecord(CLAIM_ROR);
    $this->member = member();
    $this->page = fn (): Organization => app(OrganizationFromRor::class)->handle(CLAIM_ROR);
    $this->claim = fn (array $organization, ?User $by = null, array $data = []) => $this->actingAs($by ?? $this->member)->post('/app/organizations/claim', $data + [
        'organization' => $organization, 'claimant_position' => 'Registrar', 'claimant_work_email' => 'registrar@test.example', 'authority_confirmed' => true,
    ]);
    $this->decide = fn (OrganizationClaim $claim, string $action, array $data, ?User $by = null) => $this->actingAs($by ?? staff('organization_admin'))
        ->post("/admin/verification/{$claim->fresh()->verificationRequestUlid()}/{$action}", $data);
});

it('gives an unclaimed page to its representative only after staff approve', function () {
    $page = ($this->page)();
    $this->get('/organization/'.$page->slug)->assertSee('Claim this page');
    $this->actingAs($this->member)->get('/app/organizations/claim?organization='.$page->ulid)
        ->assertInertia(fn ($p) => $p->component('App/Organizations/Claim')->where('organization.name', 'Test University'));

    ($this->claim)(['ulid' => $page->ulid])->assertSessionHasNoErrors()->assertRedirect('/app/organizations');
    $claim = OrganizationClaim::query()->sole();
    expect($claim->kind)->toBe('existing')
        ->and($page->fresh()->isPublic())->toBeTrue()
        ->and($page->fresh()->isClaimed())->toBeFalse()
        ->and($page->fresh()->roleOf($this->member))->toBeNull();
    $this->actingAs($this->member)->get('/app/org/'.$page->ulid)->assertForbidden();

    ($this->decide)($claim, 'approve', ['scope_note' => 'Checked the staff page on the official website.'])->assertSessionHasNoErrors();
    $page = $page->fresh();
    expect($page->roleOf($this->member))->toBe(OrgRole::Owner)
        ->and($page->isClaimed())->toBeTrue()
        ->and($page->verification_status)->toBe('verified')
        ->and(Membership::query()->where('organization_id', $page->id)->value('public_id'))->not->toBeNull();
    $this->get('/organization/'.$page->slug)->assertDontSee('Claim this page')->assertDontSee('Unclaimed profile');
});

it('makes the page when someone claims an institution that only ROR knows, and no person', function () {
    $people = [User::query()->count(), IndividualProfile::query()->count()];
    ($this->claim)(['ulid' => null, 'ror_id' => CLAIM_ROR])->assertSessionHasNoErrors();

    expect(Organization::query()->sole()->isClaimed())->toBeFalse()
        ->and(OrganizationClaim::query()->count())->toBe(1)
        ->and([User::query()->count(), IndividualProfile::query()->count()])->toBe($people);
});

it('leaves the page public and unclaimed after a rejection', function () {
    $page = ($this->page)();
    ($this->claim)(['ulid' => $page->ulid]);
    ($this->decide)(OrganizationClaim::query()->sole(), 'reject', ['reason_code' => 'organization_unverifiable', 'public_reason' => 'We could not confirm this.'])->assertSessionHasNoErrors();

    expect($page->fresh()->isPublic())->toBeTrue()->and($page->fresh()->isClaimed())->toBeFalse();
});

it('refuses a page with an owner, a second request, a private page and free text', function () {
    $owned = organization([], member());
    ($this->claim)(['ulid' => $owned->ulid])->assertSessionHasErrors('organization');
    $this->get('/organization/'.$owned->slug)->assertDontSee('Claim this page');

    $page = ($this->page)();
    ($this->claim)(['ulid' => $page->ulid])->assertSessionHasNoErrors();
    ($this->claim)(['ulid' => $page->ulid])->assertSessionHasErrors('organization');

    ($this->claim)(['ulid' => organization(['status' => 'pending'])->ulid])->assertSessionHasErrors('organization');
    ($this->claim)(['ulid' => null, 'name' => 'Somewhere'])->assertSessionHasErrors('organization.ulid');
    ($this->claim)(['ulid' => $page->ulid], member(), ['authority_confirmed' => false])->assertSessionHasErrors('authority_confirmed');
    expect(OrganizationClaim::query()->count())->toBe(1);
});

it('approves only the first of two people who ask for one page', function () {
    $page = ($this->page)();
    $second = member();
    ($this->claim)(['ulid' => $page->ulid]);
    ($this->claim)(['ulid' => $page->ulid], $second)->assertSessionHasNoErrors();
    [$a, $b] = OrganizationClaim::query()->orderBy('id')->get()->all();

    ($this->decide)($a, 'approve', ['scope_note' => 'Checked the official website.'])->assertSessionHasNoErrors();
    ($this->decide)($b, 'approve', ['scope_note' => 'Checked the official website.'])->assertSessionHasErrors('request');
    expect($b->fresh()->status)->toBe('submitted')
        ->and($page->fresh()->roleOf($second))->toBeNull()
        ->and(VerificationRequest::query()->where('requester_user_id', $second->id)->sole()->status->isOpen())->toBeTrue();
});

it('does not let staff who asked for the page decide about a rival', function () {
    $page = ($this->page)();
    $staff = staff('organization_admin');
    ($this->claim)(['ulid' => $page->ulid], $staff)->assertSessionHasNoErrors();
    ($this->claim)(['ulid' => $page->ulid])->assertSessionHasNoErrors();
    $rival = OrganizationClaim::query()->where('claimant_user_id', $this->member->id)->sole();

    ($this->decide)($rival, 'reject', ['reason_code' => 'organization_unverifiable'], $staff)->assertSessionHasErrors('request');
    expect($rival->fresh()->status)->toBe('submitted');
});

it('lets a member ask again after withdrawing', function () {
    $page = ($this->page)();
    ($this->claim)(['ulid' => $page->ulid]);
    $claim = OrganizationClaim::query()->sole();
    $this->post("/app/verification/{$claim->verificationRequestUlid()}/withdraw", ['purge_now' => true])->assertSessionHasNoErrors();

    expect($claim->fresh()->status)->toBe('withdrawn');
    ($this->claim)(['ulid' => $page->ulid])->assertSessionHasNoErrors();
});

it('offers "I work or study here" before a claim, and opens the affiliation form with that organization', function () {
    $page = ($this->page)();
    $address = route('app.profile.edit', ['section' => 'affiliations', 'add' => 'affiliations', 'organization' => $page->ulid]);
    $this->get('/organization/'.$page->slug)->assertSeeInOrder(['Do you work or study here?', e($address), 'Claim this page'], false);

    // The member's own profile opens the form in a popup.
    $panel = '/app/profile/panel/affiliations?add=affiliations&organization='.$page->ulid;
    $profile = $this->actingAs($this->member)->get($address)->assertRedirect()->headers->get('Location');
    $this->get($profile)->assertOk()->assertSee('data-open="'.e(url($panel)).'"', false);
    $this->get($panel)->assertInertia(fn ($p) => $p->component('App/Profile/Panel')->where('organization.ulid', $page->ulid)->where('organization.name', 'Test University'));
    $this->get('/app/profile/panel/affiliations?add=affiliations&ror='.basename(CLAIM_ROR))->assertInertia(fn ($p) => $p->where('organization.ulid', $page->ulid));
    $this->get('/app/profile/panel/affiliations')->assertInertia(fn ($p) => $p->where('organization', null));
    expect(OrganizationClaim::query()->count())->toBe(0);
});
