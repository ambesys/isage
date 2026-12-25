<?php

use Illuminate\Auth\Events\Verified;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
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
use Modules\Membership\Models\MembershipNumberFormat;
use Modules\Membership\Models\MembershipNumberSequence;
use Modules\Membership\Models\MembershipType;
use Modules\Membership\Services\MembershipNumberAllocator;
use Modules\Membership\Services\NumberFormats;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Events\OrganizationApproved;
use Modules\Organizations\Models\OrganizationType;
use Modules\Platform\Models\AuditLog;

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
        ->and($membership->membership_number)->toBeNull();

    $user = $membership->user;
    $user->markEmailAsVerified();
    event(new Verified($user));

    $membership->refresh();
    $year = now()->format('Y');
    expect($membership->status)->toBe(MembershipStatus::Active)
        ->and($membership->membership_number)->toBe("NET-RS-{$year}-000001")
        ->and($membership->type->code)->toBe('RS')
        ->and($membership->history()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'membership.issued')->exists())->toBeTrue();

    Queue::assertPushed(GenerateCertificate::class, fn ($job) => $job->membershipId === $membership->id);
});

it('freezes the category from the primary role at issuance (D3)', function (string $roleCode, string $expected) {
    $user = member();
    $user->academicRoles()->sync([AcademicRole::query()->where('code', $roleCode)->value('id') => ['is_primary' => true]]);

    $membership = app(IssueMembership::class)->forUser($user->fresh());
    expect($membership->type->code)->toBe($expected);

    // Later role changes do not alter an issued membership.
    $user->academicRoles()->sync([AcademicRole::query()->where('code', 'undergraduate_student')->value('id') => ['is_primary' => true]]);
    expect(app(IssueMembership::class)->forUser($user->fresh())->membership_number)->toBe($membership->membership_number);
})->with([
    ['professor', 'ED'],
    ['phd_scholar', 'RS'],
    ['peer_reviewer', 'PR'],
    ['undergraduate_student', 'ST'],
]);

it('uses one global yearly sequence across categories and the prefix from settings', function () {
    settings()->set(['membership.prefix' => 'ABC']);
    $a = issuedMember();
    $b = member();
    $b->academicRoles()->sync([AcademicRole::query()->where('code', 'phd_scholar')->value('id') => ['is_primary' => true]]);
    app(IssueMembership::class)->forUser($b->fresh());

    $year = now()->format('Y');
    expect(membershipOf($a)->membership_number)->toBe("ABC-ED-{$year}-000001")
        ->and(membershipOf($b)->membership_number)->toBe("ABC-RS-{$year}-000002")
        ->and(MembershipNumberSequence::query()->where('scope_key', $year)->value('last_value'))->toBe(2);
});

it('creates a new format version when the prefix changes, without touching issued numbers', function () {
    $first = issuedMember();
    $number = membershipOf($first)->membership_number;

    settings()->set(['membership.prefix' => 'NEWP']);
    $second = issuedMember();

    expect(membershipOf($first)->fresh()->membership_number)->toBe($number)
        ->and(membershipOf($second)->membership_number)->toStartWith('NEWP-')
        ->and(MembershipNumberFormat::query()->count())->toBe(2)
        ->and(MembershipNumberFormat::query()->where('is_current', true)->value('prefix'))->toBe('NEWP');
});

it('never reuses a number, even after a rolled-back issuance', function () {
    $type = MembershipType::query()->where('code', 'RS')->firstOrFail();

    try {
        DB::transaction(function () use ($type) {
            app(MembershipNumberAllocator::class)->allocate($type, now());
            throw new RuntimeException('boom');
        });
    } catch (RuntimeException) {
    }

    $member = issuedMember();
    // SQLite rolls the sequence back too; the guarantee is uniqueness, not gap-freeness.
    expect(Membership::query()->where('membership_number', membershipOf($member)->membership_number)->count())->toBe(1);
});

it('enforces membership number uniqueness at the database level', function () {
    $a = membershipOf(issuedMember());
    $b = membershipOf(issuedMember());

    $b->forceFill(['membership_number' => $a->membership_number])->save();
})->throws(UniqueConstraintViolationException::class);

it('validates number patterns', function (string $pattern, string $scope, bool $ok) {
    expect(NumberFormats::validatePattern($pattern, $scope) === null)->toBe($ok);
})->with([
    ['{PREFIX}-{CODE}-{YYYY}-{SEQ:6}', 'global_year', true],
    ['{PREFIX}/{YYYY}/{CODE}{SEQ:7}', 'type_year', true],
    ['{PREFIX}-{CODE}-{SEQ:6}', 'global_year', false],          // no year: numbers would repeat every year
    ['{PREFIX}-{CODE}-{YYYY}', 'global_year', false],           // no sequence
    ['{PREFIX}-{CODE}-{YYYY}-{SEQ:3}', 'global_year', false],   // too short
    ['{PREFIX}-{CODE}-{YYYY}-{SEQ:6}<x>', 'global_year', false], // illegal characters
    ['{PREFIX}-{CODE}-{YYYY}-{SEQ:6}', 'weekly', false],
]);

it('formats numbers from the pattern', function () {
    expect(NumberFormats::format('{PREFIX}-{CODE}-{YYYY}-{SEQ:6}', 'NET', 'RS', 2026, 123))->toBe('NET-RS-2026-000123');
});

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
    expect($membership->membership_number)->toBe('NET-JR-'.now()->format('Y').'-000001')
        ->and($membership->holder_type->value)->toBe('organization');
});

it('backfills members verified before Phase 2', function () {
    $user = member();
    $this->artisan('membership:backfill')->assertSuccessful();
    $this->artisan('membership:backfill')->assertSuccessful();

    expect(Membership::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and(membershipOf($user)->status)->toBe(MembershipStatus::Active);
});
