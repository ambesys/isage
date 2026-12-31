<?php

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Modules\Identity\Models\User;
use Modules\Identity\Support\PersonTitle;
use Modules\Membership\Models\MembershipCertificate;
use Modules\Membership\Services\CertificateName;
use Modules\Membership\Services\LatestCertificate;
use Modules\Membership\Services\MembershipCard;
use Modules\Profiles\Models\AcademicQualification;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Models\ProfessionalExperience;
use Modules\Verification\Enums\ClaimType;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationRequest;

beforeEach(function () {
    Storage::fake('private_documents');
    $this->user = issuedMember(['name' => 'Ada Lovelace']);
    $this->choose = fn (?string $title) => profileOf($this->user)->forceFill(['title' => $title])->save();
    $this->certificate = fn (): MembershipCertificate => membershipOf($this->user)->currentCertificate()->firstOrFail();
    $this->open = fn (): MembershipCertificate => app(LatestCertificate::class)->open(($this->certificate)());
    $this->printed = fn (): ?string => CertificateName::forMembership(membershipOf($this->user));
    $this->check = function (ClaimType $type, object $item, ?User $user = null): VerificationClaim {
        $request = VerificationRequest::query()->forceCreate(['requester_user_id' => ($user ?? $this->user)->id, 'subject_type' => 'user', 'subject_id' => ($user ?? $this->user)->id, 'kind' => $type->requestKind(), 'status' => 'decided', 'submitted_at' => now()]);

        return VerificationClaim::query()->forceCreate(['verification_request_id' => $request->id, 'claim_type' => $type, 'claimable_type' => $item->getMorphClass(), 'claimable_id' => $item->id, 'claim_summary' => 'As checked', 'method' => 'staff_review', 'level' => $type->level(), 'status' => 'approved', 'approved_at' => now()]);
    };
    $this->degree = fn (string $level = 'doctorate') => tap((new AcademicQualification)->forceFill(['user_id' => $this->user->id, 'degree_level' => $level, 'degree_name' => 'Degree']))->save();
    $this->position = fn (string $title, bool $current = true) => tap((new ProfessionalExperience)->forceFill(['user_id' => $this->user->id, 'experience_type' => 'employment', 'title' => $title, 'is_current' => $current]))->save();
});

it('prints a title only after its check, with the same IDs, and drops it when the check ends', function () {
    ($this->choose)('Dr.');
    $before = ($this->open)();
    expect($before->name_on_certificate)->toBe('Ada Lovelace');

    $claim = ($this->check)(ClaimType::Degree, ($this->degree)());
    $after = ($this->open)();
    expect($after->name_on_certificate)->toBe('Dr. Ada Lovelace')->and($after->public_id)->toBe($before->public_id)
        ->and($after->issued_at->equalTo($before->issued_at))->toBeTrue();
    $this->get('/verify/'.$after->public_id)->assertOk()->assertSee('Dr. Ada Lovelace');

    // /verify does not wait until somebody opens the PDF again.
    $claim->forceFill(['status' => 'revoked'])->save();
    $this->get('/verify/'.$after->public_id)->assertOk()->assertSee('Ada Lovelace')->assertDontSee('Dr. Ada Lovelace');
    expect(($this->open)()->name_on_certificate)->toBe('Ada Lovelace');
});

it('prints the part of the title that was checked', function () {
    ($this->choose)('Prof. Dr.');
    expect(($this->printed)())->toBe('Ada Lovelace');
    ($this->check)(ClaimType::Degree, ($this->degree)());
    expect(($this->printed)())->toBe('Dr. Ada Lovelace');
    ($this->check)(ClaimType::Appointment, ($this->position)('Professor of Mathematics'));
    expect(($this->printed)())->toBe('Prof. Dr. Ada Lovelace');
    ($this->choose)(null);
    expect(($this->printed)())->toBe('Ada Lovelace'); // the member's choice
});

it('does not take another check for the title', function () {
    ($this->choose)('Prof. Dr.');
    ($this->check)(ClaimType::Degree, ($this->degree)('masters'));
    ($this->check)(ClaimType::Appointment, ($this->position)('Associate Professor')); // another rank
    ($this->check)(ClaimType::Appointment, ($this->position)('Professor', false)); // no longer in this position
    $affiliation = tap((new OrganizationAffiliation)->forceFill(['user_id' => $this->user->id, 'organization_name_text' => 'Test University', 'position_title' => 'Professor', 'is_current' => true]))->save();
    ($this->check)(ClaimType::Affiliation, $affiliation);
    ($this->check)(ClaimType::Degree, ($this->degree)(), member()); // somebody else's request

    expect(($this->printed)())->toBe('Ada Lovelace');
});

it('shows the same name on the certificate, the card and the check page, and lets the member leave the title off', function () {
    ($this->choose)('Dr.');
    ($this->check)(ClaimType::Degree, ($this->degree)());
    $membership = membershipOf($this->user);
    $card = function () use ($membership): array {
        $seen = [];
        View::composer('membership::card.pdf', function ($view) use (&$seen) {
            $seen = $view->getData();
        });
        app(MembershipCard::class)->render($membership->fresh(), 'card', false);

        return [implode(' ', $seen['name']['lines']), $seen['initials']];
    };
    $save = fn (bool $title) => $this->actingAs($this->user)->put("/app/membership/{$membership->ulid}", ['public_name_on_verify' => true, 'show_title' => $title])->assertSessionHasNoErrors();

    $save(true);
    expect($card())->toBe(['Dr. Ada Lovelace', 'AL'])->and(($this->printed)())->toBe('Dr. Ada Lovelace');
    $this->get('/verify/'.$membership->public_id)->assertSee('Dr. Ada Lovelace');
    $this->get('/app/membership')->assertInertia(fn ($page) => $page->where('membership.checked_title', 'Dr.')->where('pass.name', 'Dr. Ada Lovelace'));

    $save(false);
    expect($card())->toBe(['Ada Lovelace', 'AL'])->and(($this->open)()->name_on_certificate)->toBe('Ada Lovelace');
    $this->get('/verify/'.$membership->public_id)->assertSee('Ada Lovelace')->assertDontSee('Dr. Ada');
});

it('knows the rank of a position', function (string $position, ?string $rank) {
    expect(PersonTitle::rankOf($position))->toBe($rank);
})->with([
    ['Professor', 'Prof.'], ['Full Professor of Physics', 'Prof.'], ['Dean and Professor', 'Prof.'], ['Prof. of Law', 'Prof.'],
    ['Associate Professor', 'Assoc. Prof.'], ['Assoc. Prof. of Law', 'Assoc. Prof.'], ['Assistant Professor (Physics)', 'Asst. Prof.'], ['Asst. Prof.', 'Asst. Prof.'],
    ['Adjunct Professor', null], ['Visiting Professor', null], ['Assistant to Professor Lee', null], ['Professional consultant', null], ['Lecturer', null],
]);
