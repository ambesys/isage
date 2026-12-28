<?php

use Illuminate\Auth\Events\Verified;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Actions\ChangeAccountStatus;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Models\AcademicRole;
use Modules\Membership\Actions\ChangeMembershipStatus;
use Modules\Membership\Actions\IssueMembership;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Jobs\GenerateCertificate;
use Modules\Membership\Models\Membership;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Events\OrganizationApproved;
use Modules\Organizations\Models\OrganizationType;
use Modules\Platform\Models\AuditLog;
use Modules\Shared\Enums\PublicIdKind;
use Modules\Shared\Support\PublicId;

beforeEach(function () {
    Storage::fake('private_documents');
    Queue::fake();
});

function registerViaForm(array $overrides = []): void
{
    test()->post('/register', $overrides + [
        'given_name' => 'Grace', 'family_name' => 'Hopper', 'email' => 'grace@example.org',
        'password' => 'Correct-Horse-Battery-9', 'password_confirmation' => 'Correct-Horse-Battery-9',
        'country_code' => 'US', 'roles' => ['phd_scholar', 'professor'], 'primary_role' => 'phd_scholar',
        'age_confirmed' => '1', 'terms' => '1',
    ]);
}

it('creates a pending membership at registration and issues it when the e-mail is verified', function () {
    registerViaForm();
    $membership = Membership::query()->sole();

    expect($membership->status)->toBe(MembershipStatus::Pending)
        ->and($membership->public_id)->toBeNull();

    $user = $membership->user;
    $user->markEmailAsVerified();
    event(new Verified($user));

    $membership->refresh();
    expect($membership->status)->toBe(MembershipStatus::Active)
        ->and(PublicId::kindOf($membership->public_id))->toBe(PublicIdKind::Person)
        ->and($membership->type->code)->toBe('RS')
        ->and($membership->history()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'membership.issued')->exists())->toBeTrue();

    Queue::assertPushed(GenerateCertificate::class, fn ($job) => $job->membershipId === $membership->id);
});

it('takes the category from the primary role (D3)', function (string $roleCode, string $expected) {
    $user = member();
    $user->academicRoles()->sync([AcademicRole::query()->where('code', $roleCode)->value('id') => ['is_primary' => true]]);

    expect(app(IssueMembership::class)->forUser($user->fresh())->type->code)->toBe($expected);
})->with([
    ['professor', 'ED'],
    ['phd_scholar', 'RS'],
    ['peer_reviewer', 'PR'],
    ['undergraduate_student', 'ST'],
]);

it('updates the category when the primary role changes, keeps the ID and audits it', function () {
    $user = issuedMember();
    $before = membershipOf($user);

    $this->actingAs($user)->put('/app/profile/roles', ['roles' => ['phd_scholar', 'professor'], 'primary' => 'phd_scholar'])->assertSessionHasNoErrors();

    $after = membershipOf($user);
    expect($before->type->code)->toBe('ED')
        ->and($after->type->code)->toBe('RS')
        ->and($after->public_id)->toBe($before->public_id)
        ->and(AuditLog::query()->where('action', 'membership.category_changed')->sole()->changes)->toEqual(['from' => 'ED', 'to' => 'RS']);

    // Saving roles without a change of category records nothing.
    $this->actingAs($user)->put('/app/profile/roles', ['roles' => ['phd_scholar'], 'primary' => 'phd_scholar']);
    expect(AuditLog::query()->where('action', 'membership.category_changed')->count())->toBe(1);
});

it('updates the category when an organization changes its type', function () {
    $owner = member();
    $org = organization([], $owner);
    $membership = app(IssueMembership::class)->forOrganization($org);

    $this->actingAs(staff('super_admin'))->put("/admin/organizations/{$org->ulid}", [
        'official_name' => $org->official_name, 'country_code' => 'NL',
        'organization_type_id' => OrganizationType::query()->where('code', 'academic_journal')->value('id'),
    ])->assertSessionHasNoErrors();

    expect($membership->fresh()->type->code)->toBe('JR')
        ->and($membership->fresh()->public_id)->toBe($membership->public_id)
        ->and(AuditLog::query()->where('action', 'membership.category_changed')->exists())->toBeTrue();
});

it('enforces public ID uniqueness at the database level', function () {
    $a = membershipOf(issuedMember());
    $b = membershipOf(issuedMember());

    $b->forceFill(['public_id' => $a->public_id])->save();
})->throws(UniqueConstraintViolationException::class);

it('applies the lifecycle rules, records history and notifies the member', function () {
    Notification::fake();
    $user = issuedMember();
    $membership = membershipOf($user);
    $admin = staff('membership_admin');
    $action = app(ChangeMembershipStatus::class);

    $action->handle($membership, MembershipStatus::Suspended, 'policy_breach', 'Spam reports', $admin->id);
    expect($membership->fresh()->status)->toBe(MembershipStatus::Suspended);
    Notification::assertSentTo($user, PlatformNotice::class, fn ($n) => $n->type() === 'account_status' && $n->title() === 'Membership suspended');

    expect(fn () => $action->handle($membership->fresh(), MembershipStatus::Pending, 'x'))->toThrow(ValidationException::class)
        ->and(fn () => $action->handle($membership->fresh(), MembershipStatus::Revoked, 'x', '', $admin->id))->toThrow(ValidationException::class);

    $action->handle($membership->fresh(), MembershipStatus::Revoked, 'serious_breach', 'Impersonation', $admin->id);
    $action->handle($membership->fresh(), MembershipStatus::Closed, 'account_deleted');

    expect($membership->fresh()->status)->toBe(MembershipStatus::Closed)
        ->and($membership->fresh()->closed_at)->not->toBeNull()
        ->and($membership->history()->pluck('to_status')->all())->toBe(['closed', 'revoked', 'suspended', 'active'])
        ->and(fn () => $action->handle($membership->fresh(), MembershipStatus::Active, 'x'))->toThrow(ValidationException::class);
});

it('keeps history append-only', function () {
    $history = membershipOf(issuedMember())->history()->firstOrFail();

    expect($history->update(['to_status' => 'closed']))->toBeFalse()
        ->and($history->delete())->toBeFalse();
});

it('suspends and restores the membership with the account', function () {
    $user = issuedMember();
    $admin = staff('membership_admin');
    $change = app(ChangeAccountStatus::class);

    $change->handle($user, AccountStatus::Suspended, 'Abuse', $admin);
    expect(membershipOf($user)->status)->toBe(MembershipStatus::Suspended);

    $change->handle($user->fresh(), AccountStatus::Active, 'Appeal upheld', $admin);
    expect(membershipOf($user)->status)->toBe(MembershipStatus::Active);
});

it('does not restore a membership that staff suspended separately', function () {
    $user = issuedMember();
    $admin = staff('membership_admin');
    app(ChangeMembershipStatus::class)->handle(membershipOf($user), MembershipStatus::Suspended, 'membership_decision', 'Fraudulent certificate use', $admin->id);

    app(ChangeAccountStatus::class)->handle($user, AccountStatus::Suspended, 'Abuse', $admin);
    app(ChangeAccountStatus::class)->handle($user->fresh(), AccountStatus::Active, 'Restored', $admin);

    expect(membershipOf($user)->status)->toBe(MembershipStatus::Suspended);
});

it('issues an organization membership when its claim is approved', function () {
    $rep = member();
    $org = organization(['status' => 'pending'], $rep);
    $org->update(['organization_type_id' => OrganizationType::query()->where('code', 'academic_journal')->value('id')]);

    event(new OrganizationApproved($org->fresh()));

    $membership = Membership::query()->where('organization_id', $org->id)->sole();
    expect(PublicId::kindOf($membership->public_id))->toBe(PublicIdKind::Organization)
        ->and($membership->type->code)->toBe('JR')
        ->and($membership->holder_type->value)->toBe('organization');
});

it('backfills members verified before Phase 2', function () {
    $user = member();
    $this->artisan('membership:backfill')->assertSuccessful();
    $this->artisan('membership:backfill')->assertSuccessful();

    expect(Membership::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and(membershipOf($user)->status)->toBe(MembershipStatus::Active);
});

it('never gives an ID to an unclaimed organization imported from ROR (D6)', function () {
    $unclaimed = organization(['created_via' => 'ror_import']);
    $claimed = organization(['created_via' => 'ror_import']);
    $claimed->claims()->create(['claimant_user_id' => member()->id, 'kind' => 'existing', 'claimant_position' => 'Registrar', 'status' => 'approved']);
    $rejected = organization(['created_via' => 'ror_import']);
    $rejected->claims()->create(['claimant_user_id' => member()->id, 'kind' => 'existing', 'claimant_position' => 'Registrar', 'status' => 'rejected']);
    $registered = organization();

    $this->artisan('membership:backfill')->assertSuccessful();

    expect(Membership::query()->whereNotNull('organization_id')->pluck('organization_id')->sort()->values()->all())->toBe([$claimed->id, $registered->id])
        ->and(fn () => app(IssueMembership::class)->forOrganization($unclaimed))->toThrow(RuntimeException::class);
});
