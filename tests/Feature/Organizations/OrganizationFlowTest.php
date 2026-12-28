<?php

use Illuminate\Support\Facades\Notification;
use Modules\Notifications\Notifications\PlatformNotice;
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

    $this->actingAs($this->reviewer)->post("/admin/verification/{$claim->fresh()->verificationRequestUlid()}/approve", ['scope_note' => 'Checked the official website and the registry entry.'])->assertSessionHasNoErrors();

    $org = $claim->organization->fresh();
    expect($org->status->value)->toBe('active')
        ->and($org->roleOf($this->proposer))->toBe(OrgRole::Owner)
        ->and($org->domains()->value('domain'))->toBe('example-university.edu')
        ->and(AuditLog::query()->where('action', 'organization.claim_approved')->exists())->toBeTrue();

    $this->get('/organization/'.$org->slug)
        ->assertOk()
        ->assertSee('<title>Example University of Science', false)
        ->assertSee('<link rel="canonical" href="'.url('/organization/'.$org->slug).'">', false)
        ->assertSee('Verified organization');
});

it('records a rejection reason the claimant can see', function () {
    $this->actingAs($this->proposer)->post('/app/organizations', proposal());
    $claim = OrganizationClaim::query()->firstOrFail();

    $url = "/admin/verification/{$claim->fresh()->verificationRequestUlid()}/reject";
    $this->actingAs($this->reviewer)->post($url, ['reason_code' => ''])->assertSessionHasErrors('reason_code');
    $this->actingAs($this->reviewer)->post($url, ['reason_code' => 'organization_unverifiable', 'public_reason' => 'Website does not match.'])->assertSessionHasNoErrors();

    expect($claim->organization->fresh()->status->value)->toBe('rejected');
    $this->actingAs($this->proposer)->get('/app/organizations')
        ->assertInertia(fn ($page) => $page->where('claims.0.reason', 'Website does not match.'));
});

it('does not let staff decide their own claims', function () {
    $this->actingAs($this->reviewer)->post('/app/organizations', proposal());
    $claim = OrganizationClaim::query()->firstOrFail();

    $this->actingAs($this->reviewer)->post("/admin/verification/{$claim->fresh()->verificationRequestUlid()}/approve", ['scope_note' => 'Self approval attempt here.'])->assertSessionHasErrors('request');
    expect($claim->fresh()->status)->toBe('submitted');
});

it('refuses claim decisions from members without the permission', function () {
    $this->actingAs($this->proposer)->post('/app/organizations', proposal());
    $claim = OrganizationClaim::query()->firstOrFail();

    $url = "/admin/verification/{$claim->fresh()->verificationRequestUlid()}/approve";
    $this->actingAs(member())->post($url, ['scope_note' => 'Not allowed to do this.'])->assertNotFound();
    $this->actingAs(staff('seo_manager'))->post($url, ['scope_note' => 'Not allowed to do this.'])->assertForbidden();
});

it('lets representatives edit according to their role', function (OrgRole $role, bool $canEdit) {
    $rep = member();
    $org = organization([], $rep, $role);
    $payload = ['short_name' => 'UoT', 'city' => 'Utrecht'];

    $response = $this->actingAs($rep)->put('/app/org/'.$org->ulid, $payload);
    $canEdit ? $response->assertSessionHasNoErrors() : $response->assertForbidden();
    expect($org->fresh()->short_name === 'UoT')->toBe($canEdit);
})->with([
    'owner' => [OrgRole::Owner, true],
    'admin' => [OrgRole::Admin, true],
    'editor' => [OrgRole::Editor, true],
    'viewer' => [OrgRole::Viewer, false],
]);

it('leaves the name, type and country of an organization to staff', function () {
    Notification::fake();
    $owner = member();
    $org = organization([], $owner);
    $journal = OrganizationType::query()->where('code', 'academic_journal')->value('id');
    $new = ['official_name' => 'Famous University', 'organization_type_id' => $journal, 'country_code' => 'US'];

    $this->actingAs($owner)->put('/app/org/'.$org->ulid, $new + ['short_name' => 'FU'])->assertSessionHasNoErrors();
    expect($org->fresh()->only(['official_name', 'country_code', 'short_name']))->toBe(['official_name' => 'University of Testing', 'country_code' => 'NL', 'short_name' => 'FU'])
        ->and($org->fresh()->organization_type_id)->toBe($org->organization_type_id);

    $url = '/admin/organizations/'.$org->ulid;
    $this->flushSession();
    $this->actingAs($owner)->put($url, $new)->assertNotFound();
    $this->flushSession();
    $this->actingAs(staff('seo_manager'))->put($url, $new)->assertForbidden();
    $this->flushSession();
    $admin = staff('super_admin');
    $this->actingAs($admin)->get($url.'/edit')->assertOk();
    $this->actingAs($admin)->put($url, ['official_name' => ''] + $new)->assertSessionHasErrors('official_name');
    $this->actingAs($admin)->put($url, $new)->assertSessionHasNoErrors();

    $log = AuditLog::query()->where('action', 'organization.identity_changed')->sole();
    expect($org->fresh()->official_name)->toBe('Famous University')
        ->and($log->changes['official_name'])->toEqual(['from' => 'University of Testing', 'to' => 'Famous University'])
        ->and($log->actor_user_id)->toBe($admin->id);
    Notification::assertSentTo($owner, PlatformNotice::class);
});

it('gives non-representatives no access to the workspace', function () {
    $org = organization([], member());
    $outsider = member();

    $this->actingAs($outsider)->get('/app/org/'.$org->ulid)->assertForbidden();
    $this->actingAs($outsider)->put('/app/org/'.$org->ulid, ['official_name' => 'Hijacked'])->assertForbidden();
});

it('enforces representative management rules', function () {
    Notification::fake();
    $owner = member();
    $org = organization([], $owner);
    $admin = member(['email' => 'admin-rep@example.org']);
    $admin->forceFill(['created_at' => now()->subDay()])->save();
    $org->representatives()->create(['user_id' => $admin->id, 'role' => 'admin', 'granted_via' => 'admin']);

    // Admin cannot invite another owner or admin
    $this->actingAs($admin)->post("/app/org/{$org->ulid}/representatives", ['email' => 'second@example.org', 'role' => 'owner'])->assertSessionHasErrors('role');
    // Existing representatives cannot be invited again
    $this->actingAs($owner)->post("/app/org/{$org->ulid}/representatives", ['email' => 'admin-rep@example.org', 'role' => 'editor'])->assertSessionHasErrors('email');
    // The last owner cannot leave
    $ownerMember = $org->representatives()->where('user_id', $owner->id)->first();
    $this->actingAs($owner)->delete("/app/org/{$org->ulid}/representatives/{$ownerMember->id}")->assertSessionHasErrors('member');

    expect($org->representatives()->count())->toBe(2);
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
