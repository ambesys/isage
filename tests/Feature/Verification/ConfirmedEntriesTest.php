<?php

use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Profiles\Contracts\ClaimBadges;
use Modules\Profiles\Models\AcademicQualification;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Models\ProfessionalExperience;
use Modules\Profiles\Models\ProfileItem;
use Modules\Shared\Contracts\MemberCardDetails;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Enums\ClaimType;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationRequest;
use Modules\Verification\Services\ClaimTargets;

/** A badge covers what was checked: changing the entry afterwards ends it. */
beforeEach(function () {
    $this->user = issuedMember();
    Notification::fake();
    $this->college = organization(['official_name' => 'Small College']);
    $this->famous = organization(['official_name' => 'Famous University']);
    $this->item = tap((new OrganizationAffiliation)->forceFill([
        'user_id' => $this->user->id, 'organization_id' => $this->college->id, 'position_title' => 'Lecturer', 'start_date' => '2024-09-01', 'is_current' => true,
    ]))->save();
});

function checkedEntry(ProfileItem $item, ClaimType $type, ClaimStatus $status = ClaimStatus::Approved): VerificationClaim
{
    $open = $status->isOpen();
    $request = VerificationRequest::query()->create([
        'requester_user_id' => $item->user_id, 'subject_type' => 'user', 'subject_id' => $item->user_id, 'kind' => $type->requestKind(),
        'status' => $open ? 'submitted' : 'decided', 'submitted_at' => now(),
    ]);

    return VerificationClaim::query()->create([
        'verification_request_id' => $request->id, 'claim_type' => $type, 'claimable_type' => $item->getMorphClass(), 'claimable_id' => $item->getKey(),
        'claim_summary' => 'As checked', 'status' => $status, 'level' => $type->level(), 'method' => 'staff_review', 'approved_at' => $open ? null : now(),
    ]);
}

function affiliationForm(array $changes = []): array
{
    return $changes + ['organization' => ['ulid' => test()->college->ulid, 'name' => 'Small College'], 'position_title' => 'Lecturer', 'start_date' => '2024-09', 'is_current' => true];
}

function affiliationBadges(): array
{
    return app(ClaimBadges::class)->forItems('affiliations', [test()->item->id])[test()->item->id] ?? [];
}

it('ends the badge when the member changes what was checked', function (array $changes) {
    $claim = checkedEntry($this->item, ClaimType::Affiliation);
    expect(affiliationBadges())->not->toBe([])->and(app(MemberCardDetails::class)->affiliations($this->user->id))->toHaveCount(1);

    if (isset($changes['organization'])) {
        $changes['organization'] = ['ulid' => $this->famous->ulid, 'name' => 'Famous University'];
    }
    $this->actingAs($this->user)->put('/app/profile/affiliations/'.$this->item->ulid, affiliationForm($changes))->assertSessionHasNoErrors();

    expect(affiliationBadges())->toBe([])
        ->and(app(MemberCardDetails::class)->affiliations($this->user->id))->toBe([])
        ->and($claim->fresh()->status)->toBe(ClaimStatus::Withdrawn)
        ->and($claim->events()->pluck('event')->all())->toBe(['ended_by_edit'])
        ->and($this->item->fresh()->verification_status)->toBe('self_declared');
    Notification::assertSentTo($this->user, PlatformNotice::class);
})->with([
    'another organization' => [['organization' => true]],
    'another position' => [['position_title' => 'Professor']],
    'an earlier start' => [['start_date' => '1999-09']],
]);

it('keeps the badge when nothing changed or the position ended', function (array $changes) {
    checkedEntry($this->item, ClaimType::Affiliation);
    $this->actingAs($this->user)->put('/app/profile/affiliations/'.$this->item->ulid, affiliationForm($changes))->assertSessionHasNoErrors();

    expect(affiliationBadges())->not->toBe([]);
    Notification::assertNothingSent();
})->with(['no change' => [[]], 'ended' => [['is_current' => false, 'end_date' => '2026-10']]]);

it('does not let a member change an entry while it is being checked', function (ClaimStatus $status) {
    checkedEntry($this->item, ClaimType::Affiliation, $status);
    $this->actingAs($this->user)->put('/app/profile/affiliations/'.$this->item->ulid, affiliationForm(['position_title' => 'Professor']))->assertSessionHasErrors('entry');

    expect($this->item->fresh()->position_title)->toBe('Lecturer');
})->with([ClaimStatus::Pending, ClaimStatus::MoreInfo]);

it('covers appointments and degrees, but not their descriptions', function () {
    $job = tap((new ProfessionalExperience)->forceFill(['user_id' => $this->user->id, 'experience_type' => 'employment', 'title' => 'Analyst', 'organization_name_text' => 'Some Lab', 'is_current' => true]))->save();
    $degree = tap((new AcademicQualification)->forceFill(['user_id' => $this->user->id, 'degree_name' => 'BSc', 'degree_level' => 'bachelor', 'institution_name_text' => 'Some College', 'end_year' => 2015]))->save();
    $jobClaim = checkedEntry($job, ClaimType::Appointment);
    $degreeClaim = checkedEntry($degree, ClaimType::Degree);
    $jobForm = ['experience_type' => 'employment', 'title' => 'Analyst', 'organization' => ['name' => 'Some Lab'], 'is_current' => true];

    $this->actingAs($this->user)->put('/app/profile/experience/'.$job->ulid, $jobForm + ['description' => 'New text'])->assertSessionHasNoErrors();
    expect($jobClaim->fresh()->status)->toBe(ClaimStatus::Approved);

    $this->actingAs($this->user)->put('/app/profile/experience/'.$job->ulid, ['title' => 'Director'] + $jobForm)->assertSessionHasNoErrors();
    $this->actingAs($this->user)->put('/app/profile/qualifications/'.$degree->ulid, ['degree_name' => 'PhD', 'degree_level' => 'doctorate', 'institution' => ['name' => 'Some College'], 'end_year' => 2015])->assertSessionHasNoErrors();
    expect($jobClaim->fresh()->status)->toBe(ClaimStatus::Withdrawn)->and($degreeClaim->fresh()->status)->toBe(ClaimStatus::Withdrawn);
});

it('does not start a check of an entry that changed in the meantime', function () {
    $old = $this->item->fresh();
    $this->item->forceFill(['position_title' => 'Professor'])->save();

    app(ClaimTargets::class)->lock($old);
})->throws(ValidationException::class);
