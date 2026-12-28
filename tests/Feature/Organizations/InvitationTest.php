<?php

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Console\PurgeInvitations;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Models\OrganizationInvitation;
use Modules\Platform\Models\AuditLog;

function inviteToken(): string
{
    $token = null;
    Notification::assertSentTo(new AnonymousNotifiable, PlatformNotice::class, function (PlatformNotice $n) use (&$token) {
        $token = basename((string) $n->actionUrl());

        return $n->type() === 'representative_invitation';
    });

    return (string) $token;
}

function memberInviteToken($user): string
{
    $token = null;
    Notification::assertSentTo($user, PlatformNotice::class, function (PlatformNotice $n) use (&$token) {
        $token = basename((string) $n->actionUrl());

        return $n->type() === 'representative_invitation';
    });

    return (string) $token;
}

beforeEach(function () {
    Notification::fake();
    $this->owner = member();
    $this->org = organization([], $this->owner);
});

it('grants nothing until the invited member accepts', function () {
    $invitee = member(['email' => 'new.rep@example.org']);

    $this->actingAs($this->owner)->post("/app/org/{$this->org->ulid}/representatives", ['email' => 'New.Rep@example.org', 'role' => 'editor'])->assertSessionHasNoErrors();
    expect($this->org->roleOf($invitee))->toBeNull();

    $token = memberInviteToken($invitee);
    $this->actingAs($invitee)->get("/app/invitations/{$token}")->assertOk()
        ->assertInertia(fn ($p) => $p->component('App/Invitations/Show')->where('invitation.role', 'Editor'));
    $this->actingAs($invitee)->post("/app/invitations/{$token}/accept")->assertRedirect("/app/org/{$this->org->ulid}");

    expect($this->org->fresh()->roleOf($invitee))->toBe(OrgRole::Editor)
        ->and(AuditLog::query()->where('action', 'organization.representative_added')->exists())->toBeTrue();
    Notification::assertSentTo($this->owner, PlatformNotice::class, fn ($n) => $n->type() === 'organization_update');

    // Single use.
    $this->actingAs($invitee)->get("/app/invitations/{$token}")->assertNotFound();
});

it('invites people who have not joined yet by e-mail', function () {
    $this->actingAs($this->owner)->post("/app/org/{$this->org->ulid}/representatives", ['email' => 'not.yet@example.org', 'role' => 'viewer'])->assertSessionHasNoErrors();
    $token = inviteToken();

    $later = member(['email' => 'not.yet@example.org']);
    $this->actingAs($later)->post("/app/invitations/{$token}/accept")->assertRedirect();
    expect($this->org->fresh()->roleOf($later))->toBe(OrgRole::Viewer);
});

it('hides the invitation from anyone signed in with a different address', function () {
    $this->actingAs($this->owner)->post("/app/org/{$this->org->ulid}/representatives", ['email' => 'target@example.org', 'role' => 'admin']);
    $token = inviteToken();

    $this->actingAs(member(['email' => 'attacker@example.org']))->get("/app/invitations/{$token}")->assertNotFound();
    $this->actingAs(member(['email' => 'attacker2@example.org']))->post("/app/invitations/{$token}/accept")->assertNotFound();
    $this->actingAs(member())->get('/app/invitations/'.str_repeat('a', 48))->assertNotFound();
});

it('expires invitations, lets them be declined or withdrawn', function () {
    $a = member(['email' => 'a@example.org']);
    $b = member(['email' => 'b@example.org']);
    $c = member(['email' => 'c@example.org']);

    $this->actingAs($this->owner)->post("/app/org/{$this->org->ulid}/representatives", ['email' => 'a@example.org', 'role' => 'editor']);
    $tokenA = memberInviteToken($a);
    $this->travel(15)->days();
    $this->actingAs($a)->get("/app/invitations/{$tokenA}")->assertNotFound();
    $this->travelBack();

    $this->actingAs($this->owner)->post("/app/org/{$this->org->ulid}/representatives", ['email' => 'b@example.org', 'role' => 'editor']);
    $this->actingAs($b)->post('/app/invitations/'.memberInviteToken($b).'/decline')->assertRedirect('/app/organizations');
    expect($this->org->fresh()->roleOf($b))->toBeNull();

    $this->actingAs($this->owner)->post("/app/org/{$this->org->ulid}/representatives", ['email' => 'c@example.org', 'role' => 'editor']);
    $invitation = OrganizationInvitation::query()->latest('id')->firstOrFail();
    $this->actingAs($this->owner)->delete("/app/org/{$this->org->ulid}/invitations/{$invitation->ulid}")->assertSessionHasNoErrors();
    $this->actingAs($c)->get('/app/invitations/'.memberInviteToken($c))->assertNotFound();
});

it('stores only a hash of the token and an encrypted address', function () {
    $this->actingAs($this->owner)->post("/app/org/{$this->org->ulid}/representatives", ['email' => 'secret.person@example.org', 'role' => 'viewer']);
    $token = inviteToken();

    $row = DB::table('organization_invitations')->first();
    expect(json_encode($row))->not->toContain($token)->not->toContain('secret.person');
});

it('lets only representatives who may grant the role send invitations', function () {
    $editor = member();
    $this->org->representatives()->create(['user_id' => $editor->id, 'role' => 'editor', 'granted_via' => 'admin']);

    $this->actingAs($editor)->post("/app/org/{$this->org->ulid}/representatives", ['email' => 'x@example.org', 'role' => 'viewer'])->assertForbidden();
    $this->actingAs(member())->post("/app/org/{$this->org->ulid}/representatives", ['email' => 'x@example.org', 'role' => 'viewer'])->assertForbidden();
});

it('deletes old invitations, because they hold an address', function () {
    $make = fn (string $email, array $dates) => OrganizationInvitation::query()->create($dates + ['organization_id' => $this->org->id, 'email_enc' => $email, 'email_hash' => OrganizationInvitation::emailHash($email), 'role' => 'editor', 'token_hash' => OrganizationInvitation::tokenHash($email), 'invited_by' => $this->owner->id, 'expires_at' => now()->addDays(14)]);
    $make('expired@example.org', ['expires_at' => now()->subDays(91)]);
    $make('answered@example.org', ['accepted_at' => now()->subDays(91), 'expires_at' => now()->subDays(80)]);
    $open = $make('open@example.org', []);
    $recent = $make('recent@example.org', ['expires_at' => now()->subDays(89)]);

    $this->artisan('organizations:purge-invitations')->assertSuccessful();
    expect(OrganizationInvitation::query()->orderBy('id')->pluck('id')->all())->toBe([$open->id, $recent->id]);
    $this->get('/privacy')->assertSee(PurgeInvitations::KEEP_DAYS.' days after they expired or were answered');
});
