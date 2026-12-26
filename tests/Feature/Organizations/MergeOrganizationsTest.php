<?php

use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Membership\Actions\IssueMembership;
use Modules\Membership\Models\Membership;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationClaim;
use Modules\Organizations\Models\OrganizationType;
use Modules\Organizations\Models\RorUpdateProposal;
use Modules\Organizations\Ror\OrganizationFromRor;
use Modules\Platform\Models\AuditLog;
use Modules\Profiles\Models\AcademicQualification;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Models\Project;
use Modules\Profiles\Models\SupervisedThesis;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationRequest;

const MERGE_ROR_A = 'https://ror.org/042nb2s44';
const MERGE_ROR_B = 'https://ror.org/03vek6s52';

beforeEach(function () {
    rorTestRecord(MERGE_ROR_A);
    rorTestRecord(MERGE_ROR_B, ['name' => 'Second University']);
    $this->staff = staff('organization_admin');
    $this->fromRor = fn (string $id): Organization => app(OrganizationFromRor::class)->handle($id);
    $this->merge = fn (Organization $duplicate, Organization $keep, ?User $by = null, array $data = []) => $this->actingAs($by ?? $this->staff)
        ->post("/admin/organizations/{$duplicate->ulid}/merge", $data + ['into' => $keep->ulid, 'confirmed' => true]);
});

it('moves everything to the kept page and redirects the old address', function () {
    Notification::fake();
    [$a, $b, $person] = [member(), member(), member()];
    $keep = organization(['official_name' => 'Kept University'], $a);
    $keep->representatives()->create(['user_id' => $b->id, 'role' => 'viewer', 'granted_via' => 'invite']);
    $duplicate = organization(['official_name' => 'Kept Univ.'], $b);
    $third = member();
    $duplicate->representatives()->create(['user_id' => $third->id, 'role' => 'editor', 'granted_via' => 'invite']);
    $child = organization(['parent_organization_id' => $duplicate->id]);
    $duplicate->domains()->create(['domain' => 'kept.example', 'is_primary' => true]);
    foreach ([$keep, $duplicate] as $o) {
        $o->departments()->create(['kind' => 'department', 'name' => 'Physics', 'slug' => 'physics']);
    }
    $physics = $duplicate->departments()->sole();
    $duplicate->departments()->create(['kind' => 'lab', 'name' => 'Optics', 'slug' => 'optics', 'parent_department_id' => $physics->id]);
    $affiliation = OrganizationAffiliation::query()->forceCreate(['user_id' => $person->id, 'organization_id' => $duplicate->id, 'position_title' => 'Lecturer', 'is_current' => true]);
    $degree = AcademicQualification::query()->forceCreate(['user_id' => $person->id, 'institution_id' => $duplicate->id, 'degree_level' => 'masters', 'degree_name' => 'MSc']);
    $project = Project::query()->forceCreate(['user_id' => $person->id, 'organization_id' => $duplicate->id, 'title' => 'A project']);
    $thesis = SupervisedThesis::query()->forceCreate(['user_id' => $person->id, 'institution_id' => $duplicate->id, 'title' => 'A thesis', 'degree_level' => 'masters', 'role' => 'supervisor']);

    $this->actingAs($this->staff)->get("/admin/organizations/{$duplicate->ulid}/merge?into={$keep->ulid}")
        ->assertInertia(fn ($p) => $p->component('Admin/Organizations/Merge')->where('obstacle', null)->where('duplicate.profile_entries', 4)->where('keep.name', 'Kept University'));
    ($this->merge)($duplicate, $keep)->assertSessionHasNoErrors()->assertRedirect('/admin/organizations');

    $keep = $keep->fresh();
    expect($keep->official_name)->toBe('Kept University')
        ->and($keep->roleOf($a))->toBe(OrgRole::Owner)
        ->and($keep->roleOf($b))->toBe(OrgRole::Owner) // the higher of the two roles
        ->and($keep->roleOf($third))->toBe(OrgRole::Editor)
        ->and($keep->representatives()->count())->toBe(3)
        ->and($affiliation->fresh()->organization_id)->toBe($keep->id)
        ->and($degree->fresh()->institution_id)->toBe($keep->id)
        ->and($project->fresh()->organization_id)->toBe($keep->id)
        ->and($thesis->fresh()->institution_id)->toBe($keep->id)
        ->and($child->fresh()->parent_organization_id)->toBe($keep->id)
        ->and($keep->domains()->value('domain'))->toBe('kept.example')
        ->and($keep->departments()->pluck('slug')->sort()->values()->all())->toBe(['optics', 'physics'])
        ->and($keep->departments()->where('slug', 'optics')->sole()->parent_department_id)->toBe($keep->departments()->where('slug', 'physics')->sole()->id);

    $gone = Organization::withTrashed()->find($duplicate->id);
    expect($gone->trashed())->toBeTrue()->and($gone->merged_into_id)->toBe($keep->id);
    $this->get('/organization/'.$duplicate->slug)->assertRedirect('/organization/'.$keep->slug)->assertStatus(301);
    expect(AuditLog::query()->where('action', 'organization.merged')->count())->toBe(1);
    Notification::assertSentTo([$a, $b, $third], PlatformNotice::class);
    Notification::assertNotSentTo($person, PlatformNotice::class);
});

it('keeps old addresses working after a second merge', function () {
    [$one, $two, $three] = [organization(), organization(), organization()];
    ($this->merge)($one, $two)->assertSessionHasNoErrors();
    ($this->merge)($two, $three)->assertSessionHasNoErrors();

    $this->get('/organization/'.$one->slug)->assertRedirect('/organization/'.$three->slug);
    expect(Organization::withTrashed()->find($one->id)->merged_into_id)->toBe($three->id);
});

it('refuses two institutions that ROR lists separately, but not a retired record', function () {
    [$a, $b] = [($this->fromRor)(MERGE_ROR_A), ($this->fromRor)(MERGE_ROR_B)];
    ($this->merge)($b, $a)->assertSessionHasErrors('merge');
    expect($b->fresh())->not->toBeNull();

    rorTestRecord(MERGE_ROR_A, ['status' => 'inactive', 'successors' => [MERGE_ROR_B]]);
    RorUpdateProposal::query()->create(['organization_id' => $a->id, 'audience' => 'staff', 'kind' => 'successor', 'changes' => ['from' => MERGE_ROR_A, 'candidates' => [MERGE_ROR_B]], 'changes_hash' => str_repeat('a', 64), 'asked_at' => now()]);
    ($this->merge)($b, $a)->assertSessionHasNoErrors(); // the retired page stays and takes the active ID

    expect($a->fresh()->rorId->value)->toBe(MERGE_ROR_B)
        ->and($a->fresh()->official_name)->toBe('Second University')
        ->and(LinkedIdentifier::query()->where('type', 'ror')->count())->toBe(1)
        ->and(RorUpdateProposal::query()->pending()->count())->toBe(0);
});

it('settles a disputed ROR ID and only asks the representatives about new details', function () {
    $owner = member();
    $own = organization(['official_name' => 'Our University'], $owner);
    $imported = ($this->fromRor)(MERGE_ROR_A);
    $this->actingAs($owner)->post("/app/org/{$own->ulid}/identifiers", ['type' => 'ror', 'value' => MERGE_ROR_A])->assertSessionHasNoErrors();
    expect(LinkedIdentifier::query()->where('status', 'disputed')->count())->toBe(1);

    ($this->merge)($imported, $own)->assertSessionHasNoErrors();
    expect($own->fresh()->rorId->value)->toBe(MERGE_ROR_A)
        ->and(LinkedIdentifier::query()->count())->toBe(1)
        ->and($own->fresh()->official_name)->toBe('Our University') // never changed without them
        ->and(RorUpdateProposal::query()->pending()->sole()->audience)->toBe('representative');
});

it('turns a registration that repeats an existing page into a request for that page', function () {
    $page = ($this->fromRor)(MERGE_ROR_A);
    $proposer = member();
    $this->actingAs($proposer)->post('/app/organizations', [
        'official_name' => 'Test Univ', 'organization_type_id' => OrganizationType::query()->where('code', 'university')->value('id'),
        'country_code' => 'GB', 'claimant_position' => 'Registrar', 'authority_confirmed' => true,
    ])->assertSessionHasNoErrors();
    $claim = OrganizationClaim::query()->sole();

    ($this->merge)($claim->organization, $page)->assertSessionHasNoErrors();
    expect($page->fresh()->isClaimed())->toBeFalse()
        ->and($page->fresh()->roleOf($proposer))->toBeNull()
        ->and($claim->fresh()->kind)->toBe('existing')
        ->and(VerificationRequest::query()->sole()->subject_id)->toBe($page->id)
        ->and(VerificationClaim::query()->where('claimable_id', $page->id)->count())->toBe(2);

    $this->post("/admin/verification/{$claim->fresh()->verificationRequestUlid()}/approve", ['scope_note' => 'Checked the official website.'])->assertSessionHasNoErrors();
    expect($page->fresh()->roleOf($proposer))->toBe(OrgRole::Owner);
});

it('leaves one membership and never reuses the other public ID', function () {
    [$keep, $duplicate, $bare] = [organization([], member()), organization([], member()), organization()];
    $kept = app(IssueMembership::class)->forOrganization($keep);
    $extra = app(IssueMembership::class)->forOrganization($duplicate);

    ($this->merge)($duplicate, $keep)->assertSessionHasNoErrors();
    expect($kept->fresh()->status->value)->toBe('active')
        ->and($extra->fresh()->status->value)->toBe('closed')
        ->and($extra->fresh()->public_id)->toBe($extra->public_id);

    ($this->merge)($keep, $bare)->assertSessionHasNoErrors(); // the kept page has none: the ID moves with the institution
    expect(Membership::query()->where('organization_id', $bare->id)->sole()->public_id)->toBe($kept->public_id);
});

it('refuses the same page, a page that is not public, a missing confirmation and people with an interest', function () {
    $owner = member();
    [$a, $b] = [organization([], $owner), organization()];
    ($this->merge)($a, $a)->assertSessionHasErrors('merge');
    ($this->merge)($a, $b, null, ['confirmed' => false])->assertSessionHasErrors('confirmed');
    ($this->merge)($a, organization(['status' => 'suspended']))->assertNotFound();
    ($this->merge)(organization(['status' => 'suspended']), $a)->assertSessionHasErrors('merge');

    $insider = staff('organization_admin');
    $b->representatives()->create(['user_id' => $insider->id, 'role' => 'viewer', 'granted_via' => 'invite']);
    ($this->merge)($a, $b, $insider)->assertSessionHasErrors('merge');

    ($this->merge)($a, $b, $owner)->assertNotFound();
    expect(Organization::onlyTrashed()->count())->toBe(0);
});
