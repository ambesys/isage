<?php

use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\NameChange;
use Modules\Identity\Notifications\ResetPasswordLink;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Platform\Models\AuditLog;
use Modules\Profiles\Models\AcademicQualification;
use Modules\Profiles\Models\ProfileLink;
use Modules\Profiles\Support\ProfileSections;

beforeEach(function () {
    Notification::fake();
    $this->user = member(['name' => 'Maya Example']);
    $this->profile = profileOf($this->user);
    $this->base = "/admin/members/{$this->user->ulid}/profile";
    $this->why = ['staff_reason' => 'The member asked by e-mail.', 'staff_agreed' => true];
    $this->actingAs($this->admin = staff('super_admin'));
});

it('is only for Super Administrators, and never for the own profile', function () {
    foreach (['platform_admin', 'membership_admin', 'verification_officer', 'support_admin'] as $role) {
        $this->actingAs(staff($role))->get($this->base)->assertForbidden();
        $this->put("{$this->base}/basics", ['headline' => 'X'] + $this->why)->assertForbidden();
    }
    $this->actingAs($this->user)->get($this->base)->assertNotFound(); // members do not learn that the staff area exists
    $this->actingAs($this->admin)->get("/admin/members/{$this->admin->ulid}/profile")->assertForbidden();
    expect($this->profile->fresh()->headline)->not->toBe('X');
});

it('needs a reason and the member\'s agreement for every change', function () {
    $this->put("{$this->base}/basics", ['headline' => 'New'])->assertSessionHasErrors(['staff_reason', 'staff_agreed']);
    $this->post("{$this->base}/qualifications", ['degree_level' => 'masters', 'degree_name' => 'MA'])->assertSessionHasErrors('staff_reason');
    $this->put("{$this->base}/name", ['given_name' => 'Other', 'staff_reason' => 'Spelling mistake'])->assertSessionHasErrors('staff_agreed');

    expect($this->profile->fresh()->headline)->not->toBe('New')->and(AcademicQualification::query()->count())->toBe(0)->and($this->user->fresh()->name)->toBe('Maya Example');
    Notification::assertNothingSent();
});

it('saves the change, tells the member and keeps the reason but not the text in the audit log', function () {
    $this->put("{$this->base}/basics", ['headline' => 'Secret headline', 'country_code' => 'IN'] + $this->why)->assertSessionHasNoErrors();

    expect($this->profile->fresh()->headline)->toBe('Secret headline');
    $log = AuditLog::query()->where('action', 'profile.corrected_by_staff')->sole();
    expect($log->actor_user_id)->toBe($this->admin->id)->and($log->changes)->toBe(['part' => 'Headline, about and place', 'reason' => 'The member asked by e-mail.']);
    Notification::assertSentTo($this->user, PlatformNotice::class, fn ($n) => $n->title() === 'Our staff changed your profile' && in_array('Reason: The member asked by e-mail.', $n->lines(), true));
});

it('adds, changes and removes entries of this member only', function () {
    $field = collect(ProfileSections::items()['qualifications']['fields'])->firstWhere('type', 'organization')['name'];
    $entry = ['degree_level' => 'masters', 'degree_name' => 'M.Ed', $field => ['name' => 'Example University']] + $this->why;
    $this->post("{$this->base}/qualifications", $entry)->assertSessionHasNoErrors();
    $item = AcademicQualification::query()->where('user_id', $this->user->id)->sole();

    $this->put("{$this->base}/qualifications/{$item->ulid}", ['degree_name' => 'M.A.'] + $entry)->assertSessionHasNoErrors();
    expect($item->fresh()->degree_name)->toBe('M.A.');

    $other = member();
    $this->put("/admin/members/{$other->ulid}/profile/qualifications/{$item->ulid}", $entry)->assertNotFound();
    $this->delete("{$this->base}/qualifications/{$item->ulid}", $this->why)->assertSessionHasNoErrors();
    expect(AcademicQualification::query()->count())->toBe(0);
});

it('cannot touch an ORCID iD the member proved', function () {
    $link = tap((new ProfileLink)->forceFill(['user_id' => $this->user->id, 'type' => 'orcid', 'value' => '0000-0002-1825-0097']))->save();
    $link->forceFill(['status' => 'verified', 'verified_at' => now()])->save(); // typing a value always starts unproven
    $this->delete("{$this->base}/links/{$link->ulid}", $this->why)->assertSessionHasErrors('entry');
    $this->put("{$this->base}/links/{$link->ulid}", ['type' => 'orcid', 'value' => '0000-0001-5109-3700', 'visibility' => 'public'] + $this->why)->assertSessionHasErrors('entry');
    expect($link->fresh()->value)->toBe('0000-0002-1825-0097');
});

it('changes the name everywhere, unless the member already asked for a change', function () {
    $this->put("{$this->base}/name", ['given_name' => 'Maia', 'family_name' => 'Example'] + $this->why)->assertSessionHasNoErrors();
    expect($this->user->fresh()->name)->toBe('Maia Example')->and($this->profile->fresh()->display_name)->toBe('Maia Example')
        ->and(NameChange::query()->sole()->only(['status', 'previous_name', 'decided_by']))->toBe(['status' => 'approved', 'previous_name' => 'Maya Example', 'decided_by' => $this->admin->id]);
    Notification::assertSentTo($this->user, PlatformNotice::class, fn ($n) => $n->title() === 'Your name was changed');

    $this->actingAs($this->user)->post('/app/profile/name-change', ['given_name' => 'Maja', 'family_name' => 'Example', 'reason' => 'I prefer this spelling.'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->put("{$this->base}/name", ['given_name' => 'Mia'] + $this->why)->assertSessionHasErrors('given_name');
});

it('sends a password link to the member without showing it to staff', function () {
    $this->post("/admin/members/{$this->user->ulid}/password-link")->assertSessionHas('success');
    Notification::assertSentTo($this->user, ResetPasswordLink::class);
    $this->actingAs(staff('verification_officer'))->post("/admin/members/{$this->user->ulid}/password-link")->assertForbidden();
});
