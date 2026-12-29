<?php

use Inertia\Testing\AssertableInertia;
use Modules\Identity\Models\User;
use Modules\Leads\Models\InvitedMember;
use Modules\Leads\Models\InviteLink;
use Modules\Leads\Services\PersonalInvitations;

beforeEach(function () {
    $this->inviter = member(['name' => 'Maya Inviter']);
    $this->url = app(PersonalInvitations::class)->for($this->inviter->id)['url'];
    // Signs up as a new person who opened the link before.
    $this->join = fn (string $email) => $this->post('/register', array_replace([
        'given_name' => 'Grace',
        'family_name' => 'Hopper',
        'email' => 'grace@example.org',
        'password' => 'correct-horse-42',
        'password_confirmation' => 'correct-horse-42',
        'country_code' => 'US',
        'roles' => ['professor', 'peer_reviewer'],
        'primary_role' => 'professor',
        'age_confirmed' => '1',
        'terms' => '1',
    ], ['email' => $email]))->assertSessionHasNoErrors();
});

it('gives every member one link of their own', function () {
    $home = fn (User $user) => $this->actingAs($user)->get('/app')->assertOk();
    $home($this->inviter)->assertInertia(fn (AssertableInertia $p) => $p->where('invitation', ['url' => $this->url, 'joined' => 0]));
    $home($other = member())->assertInertia(fn (AssertableInertia $p) => $p->where('invitation.url', fn (string $u) => $u !== $this->url));
    $home($this->inviter);
    expect(InviteLink::query()->count())->toBe(2)->and($this->url)->toMatch('~/i/[a-hjkmnp-z2-9]{10}$~');

    settings()->set(['registration.open' => false], $other->id);
    $home($this->inviter)->assertInertia(fn (AssertableInertia $p) => $p->where('invitation', null));
});

it('shows who invited, and counts the new member once the address is confirmed', function () {
    $this->get($this->url)->assertRedirect('/join')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get('/join')->assertOk()->assertSee('Maya Inviter')->assertSee('invited you to join');

    ($this->join)('new.colleague@example.org');
    $new = User::query()->firstWhere('email', 'new.colleague@example.org');
    expect(InvitedMember::query()->sole())->user_id->toBe($new->id)->invited_by->toBe($this->inviter->id);

    $count = fn (): int => app(PersonalInvitations::class)->for($this->inviter->id)['joined'];
    expect($count())->toBe(0);
    $new->forceFill(['email_verified_at' => now()])->save();
    expect($count())->toBe(1);
});

it('names nobody for an unknown link or an account that is not active', function () {
    $this->get('/i/abcdefghjk')->assertRedirect('/join');
    $this->get('/join')->assertDontSee('invited you to join');

    $this->inviter->forceFill(['status' => 'suspended'])->save();
    $this->get($this->url)->assertRedirect('/join');
    $this->get('/join')->assertDontSee('Maya Inviter');
});

it('does nothing for someone who is signed in already', function () {
    $this->actingAs(member())->get($this->url)->assertRedirect('/join')->assertSessionMissing('personal_invitation');
});

it('forgets the link and who invited when an account is deleted', function () {
    $new = member();
    InvitedMember::query()->create(['user_id' => $new->id, 'invited_by' => $this->inviter->id]);
    foreach (app()->tagged('personal-data') as $data) {
        if ($data->key() === 'invitation') {
            expect($data->export($new->id))->toBe(['joined_through_a_member' => true]);
            $data->anonymise($this->inviter->id);
        }
    }
    expect(InvitedMember::query()->count())->toBe(0)->and(InviteLink::query()->where('user_id', $this->inviter->id)->exists())->toBeFalse();
});
