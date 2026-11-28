<?php

use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationClaim;
use Modules\Organizations\Models\OrganizationType;
use Modules\Platform\Models\AuditLog;

function proposal(array $overrides = []): array
{
    return $overrides + [
        'official_name' => 'Example University of Science',
        'organization_type_id' => OrganizationType::query()->where('code', 'university')->value('id'),
        'country_code' => 'IN', 'city' => 'Pune', 'website_url' => 'https://www.example-university.edu',
        'description' => 'A public research university.',
        'claimant_position' => 'Registrar', 'claimant_work_email' => 'registrar@example-university.edu',
        'authority_confirmed' => true,
    ];
}

beforeEach(function () {
    $this->proposer = member();
    $this->reviewer = staff('organization_admin');
});

it('lets a member propose an organization that stays private until reviewed', function () {
    $this->actingAs($this->proposer)->post('/app/organizations', proposal())->assertRedirect('/app/organizations');

    $org = Organization::query()->firstOrFail();
    expect($org->status->value)->toBe('pending')
        ->and($org->slug)->toBe('example-university-of-science')
        ->and($org->representatives()->count())->toBe(0); // no control before approval

    $this->get('/organization/'.$org->slug)->assertNotFound();
    $this->actingAs($this->proposer)->get('/app/org/'.$org->ulid)->assertForbidden();
});

it('requires the proposer to confirm their authority', function () {
    $this->actingAs($this->proposer)->post('/app/organizations', proposal(['authority_confirmed' => false]))->assertSessionHasErrors('authority_confirmed');
});

it('publishes the organization and makes the claimant owner on approval', function () {
    $this->actingAs($this->proposer)->post('/app/organizations', proposal());
    $claim = OrganizationClaim::query()->firstOrFail();

    $this->actingAs($this->reviewer)->post("/admin/organization-claims/{$claim->ulid}/approve")->assertSessionHasNoErrors();

    $org = $claim->organization->fresh();
    expect($org->status->value)->toBe('active')
        ->and($org->roleOf($this->proposer))->toBe(OrgRole::Owner)
        ->and($org->domains()->value('domain'))->toBe('example-university.edu')
        ->and(AuditLog::query()->where('action', 'organization.claim_approved')->exists())->toBeTrue();

    $this->get('/organization/'.$org->slug)
        ->assertOk()
        ->assertSee('<title>Example University of Science', false)
        ->assertSee('<link rel="canonical" href="'.url('/organization/'.$org->slug).'">', false)
        ->assertSee('verification pending');
});

it('records a rejection reason the claimant can see', function () {
    $this->actingAs($this->proposer)->post('/app/organizations', proposal());
    $claim = OrganizationClaim::query()->firstOrFail();

    $this->actingAs($this->reviewer)->post("/admin/organization-claims/{$claim->ulid}/reject", ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($this->reviewer)->post("/admin/organization-claims/{$claim->ulid}/reject", ['reason' => 'Website does not match.'])->assertSessionHasNoErrors();

    expect($claim->organization->fresh()->status->value)->toBe('rejected');
    $this->actingAs($this->proposer)->get('/app/organizations')
        ->assertInertia(fn ($page) => $page->where('claims.0.reason', 'Website does not match.'));
});

it('does not let staff decide their own claims', function () {
    $this->actingAs($this->reviewer)->post('/app/organizations', proposal());
    $claim = OrganizationClaim::query()->firstOrFail();

    $this->actingAs($this->reviewer)->post("/admin/organization-claims/{$claim->ulid}/approve")->assertSessionHasErrors('claim');
    expect($claim->fresh()->status)->toBe('submitted');
});

it('refuses claim decisions from members without the permission', function () {
    $this->actingAs($this->proposer)->post('/app/organizations', proposal());
    $claim = OrganizationClaim::query()->firstOrFail();

    $this->actingAs(member())->post("/admin/organization-claims/{$claim->ulid}/approve")->assertNotFound();
    $this->actingAs(staff('seo_manager'))->post("/admin/organization-claims/{$claim->ulid}/approve")->assertForbidden();
});

it('lets representatives edit according to their role', function (OrgRole $role, bool $canEdit) {
    $rep = member();
    $org = organization([], $rep, $role);
    $payload = ['official_name' => 'Renamed University', 'organization_type_id' => $org->organization_type_id, 'country_code' => 'NL'];

    $response = $this->actingAs($rep)->put('/app/org/'.$org->ulid, $payload);
    $canEdit ? $response->assertSessionHasNoErrors() : $response->assertForbidden();
    expect($org->fresh()->official_name === 'Renamed University')->toBe($canEdit);
})->with([
    'owner' => [OrgRole::Owner, true],
    'admin' => [OrgRole::Admin, true],
    'editor' => [OrgRole::Editor, true],
    'viewer' => [OrgRole::Viewer, false],
]);

it('gives non-representatives no access to the workspace', function () {
    $org = organization([], member());
    $outsider = member();

    $this->actingAs($outsider)->get('/app/org/'.$org->ulid)->assertForbidden();
    $this->actingAs($outsider)->put('/app/org/'.$org->ulid, ['official_name' => 'Hijacked'])->assertForbidden();
});

it('enforces representative management rules', function () {
    $owner = member();
    $org = organization([], $owner);
    $admin = member(['email' => 'admin-rep@example.org']);
    member(['email' => 'second@example.org']);
    member(['email' => 'unverified@example.org', 'email_verified_at' => null]);

    // Owner adds an admin
    $this->actingAs($owner)->post("/app/org/{$org->ulid}/representatives", ['email' => 'admin-rep@example.org', 'role' => 'admin'])->assertSessionHasNoErrors();
    // Admin cannot create another owner or admin
    $this->actingAs($admin)->post("/app/org/{$org->ulid}/representatives", ['email' => 'second@example.org', 'role' => 'owner'])->assertSessionHasErrors('role');
    // Representatives must be verified members
    $this->actingAs($owner)->post("/app/org/{$org->ulid}/representatives", ['email' => 'unverified@example.org', 'role' => 'editor'])->assertSessionHasErrors('email');
    // The last owner cannot leave
    $ownerMember = $org->representatives()->where('user_id', $owner->id)->first();
    $this->actingAs($owner)->delete("/app/org/{$org->ulid}/representatives/{$ownerMember->id}")->assertSessionHasErrors('member');

    expect($org->representatives()->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'organization.representative_added')->count())->toBe(1);
});

it('manages departments shown on the public page', function () {
    $owner = member();
    $org = organization([], $owner);

    $this->actingAs($owner)->post("/app/org/{$org->ulid}/departments", ['kind' => 'department', 'name' => 'Department of Physics'])->assertSessionHasNoErrors();
    $this->get('/organization/'.$org->slug)->assertSee('Department of Physics');

    $dept = $org->departments()->first();
    $this->actingAs(member())->delete("/app/org/{$org->ulid}/departments/{$dept->ulid}")->assertForbidden();
});

it('offers only public organizations in the lookup', function () {
    organization(['official_name' => 'Visible Institute', 'slug' => 'visible-institute']);
    organization(['official_name' => 'Hidden Institute', 'slug' => 'hidden-institute', 'status' => 'pending']);

    $this->actingAs(member())->getJson('/app/lookup/organizations?q=Institute')
        ->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'Visible Institute');
});
