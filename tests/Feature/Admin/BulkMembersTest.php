<?php

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Actions\AccountDeletion;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Models\AccountDeletionRequest;
use Modules\Identity\Models\User;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Platform\Models\AuditLog;

function bulk(User $staff, string $action, array $members, array $more = [])
{
    return test()->actingAs($staff)->from('/admin/members')->post('/admin/members/bulk', ['action' => $action, 'members' => array_map(fn (User $u) => $u->ulid, $members)] + $more);
}

it('suspends and restores several members, with a message and an audit entry for each', function () {
    Notification::fake();
    $staff = staff('membership_admin');
    [$a, $b, $other] = [member(), member(), member()];

    bulk($staff, 'suspend', [$a, $b], ['reason' => 'Copied profiles'])->assertRedirect('/admin/members')->assertSessionHas('success', '2 accounts suspended.')->assertSessionMissing('warning');
    expect([$a->fresh()->status, $b->fresh()->status, $other->fresh()->status])->toBe([AccountStatus::Suspended, AccountStatus::Suspended, AccountStatus::Active])
        ->and(AuditLog::query()->where('action', 'user.status_changed')->where('actor_user_id', $staff->id)->count())->toBe(2);
    Notification::assertSentTo([$a, $b], PlatformNotice::class);

    bulk($staff, 'restore', [$a, $other], ['reason' => 'Checked again'])->assertSessionHas('success', '1 account restored.')
        ->assertSessionHas('warning', fn (string $w) => str_contains($w, $other->name) && str_contains($w, 'not suspended'));
    expect($a->fresh()->isActive())->toBeTrue();
});

it('skips the person themselves and Super Administrators, and still changes the others', function () {
    $staff = staff('membership_admin');
    [$super, $member] = [staff('super_admin'), member()];

    bulk($staff, 'suspend', [$staff, $super, $member], ['reason' => 'Testing the limits'])->assertSessionHas('success', '1 account suspended.')->assertSessionHas('warning');
    expect([$staff->fresh()->isActive(), $super->fresh()->isActive(), $member->fresh()->isActive()])->toBe([true, true, false]);
});

it('sends the verification e-mail again to unverified members only', function () {
    Notification::fake();
    [$new, $verified] = [member(['email_verified_at' => null]), member()];

    bulk(staff('membership_admin'), 'remind', [$new, $verified])->assertSessionHas('success', '1 verification e-mail sent again.')->assertSessionHas('warning');
    Notification::assertSentTo($new, VerifyEmail::class);
    Notification::assertNotSentTo($verified, VerifyEmail::class);
});

it('lets only a Super Administrator schedule deletions, with a reason and a confirmation', function () {
    Notification::fake();
    $member = member();
    $ok = ['reason' => 'Automated spam account', 'confirm' => true];
    bulk(staff('platform_admin'), 'delete', [$member], $ok)->assertSessionHasErrors('action');

    $super = staff('super_admin');
    bulk($super, 'delete', [$member], ['reason' => 'Automated spam account'])->assertSessionHasErrors('confirm');
    bulk($super, 'delete', [$member], ['confirm' => true])->assertSessionHasErrors('reason');
    expect($member->fresh()->isActive())->toBeTrue();

    $colleague = staff('content_moderator');
    bulk($super, 'delete', [$member, $colleague], $ok)->assertSessionHas('success', '1 account is scheduled for deletion.')->assertSessionHas('warning');
    expect($member->fresh()->status)->toBe(AccountStatus::PendingDeletion)->and($colleague->fresh()->isActive())->toBeTrue()
        ->and(AccountDeletionRequest::query()->sole()->scheduled_for->isAfter(now()->addDay()))->toBeTrue();
    Notification::assertSentTo($member, PlatformNotice::class, fn (PlatformNotice $n) => str_contains(json_encode($n->toArray($member)), 'Automated spam account'));

    bulk($super, 'keep', [$member])->assertSessionHas('success', '1 deletion cancelled.');
    expect($member->fresh()->isActive())->toBeTrue();
});

it('deletes spam accounts at once, without a reason or a message', function () {
    Notification::fake();
    [$spam, $waiting, $other] = [issuedMember(), member(), member()];
    app(AccountDeletion::class)->request($waiting, null);
    $super = staff('super_admin');
    $colleague = staff('content_moderator');
    Notification::fake(); // forget the messages so far

    bulk(staff('platform_admin'), 'spam', [$spam], ['confirm' => true])->assertSessionHasErrors('action');
    bulk($super, 'spam', [$spam])->assertSessionHasErrors('confirm');
    expect($spam->fresh()->isActive())->toBeTrue();

    $address = $spam->email;
    bulk($super, 'spam', [$spam, $waiting, $colleague, $super], ['confirm' => true])->assertSessionHasNoErrors()
        ->assertSessionHas('success', '2 accounts deleted.')->assertSessionHas('warning');

    expect([$spam->fresh()->status, $waiting->fresh()->status])->toBe([AccountStatus::Anonymized, AccountStatus::Anonymized])
        ->and(User::query()->where('email', $address)->exists())->toBeFalse()
        ->and(membershipOf($spam)->fresh()->status->value)->toBe('closed')
        ->and([$other->fresh()->isActive(), $colleague->fresh()->isActive(), $super->fresh()->isActive()])->toBe([true, true, true])
        ->and(AccountDeletionRequest::query()->where('status', 'completed')->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'user.deleted_as_spam')->where('actor_user_id', $super->id)->count())->toBe(2);
    Notification::assertNothingSent();
});

it('keeps a suspended account suspended when its deletion is cancelled', function () {
    $member = member();
    bulk(staff('membership_admin'), 'suspend', [$member], ['reason' => 'Copied profile']);

    app(AccountDeletion::class)->request($member->fresh(), null);
    expect($member->fresh()->status)->toBe(AccountStatus::PendingDeletion);
    $this->actingAs($member->fresh())->post('/app/settings/data/delete/cancel')->assertSessionHas('success', 'Deletion cancelled. Your account is still suspended.');
    expect($member->fresh()->status)->toBe(AccountStatus::Suspended);
});

it('refuses staff without the permission, visitors, and more than a page of members', function () {
    $member = member();
    bulk(staff('verification_officer'), 'suspend', [$member], ['reason' => 'Not allowed'])->assertSessionHasErrors('action');
    bulk(member(), 'suspend', [$member], ['reason' => 'Not allowed'])->assertNotFound();
    $this->actingAs(staff('super_admin'))->post('/admin/members/bulk', ['action' => 'remind', 'members' => array_map(fn () => (string) str()->ulid(), range(1, 26))])->assertSessionHasErrors('members');
    expect($member->fresh()->isActive())->toBeTrue();

    $this->actingAs(staff('verification_officer'))->get('/admin/members')->assertInertia(fn ($p) => $p->where('actions', []));
    $this->actingAs(staff('super_admin'))->get('/admin/members')->assertInertia(fn ($p) => $p->where('actions', ['suspend', 'restore', 'remind', 'delete', 'spam', 'keep']));
});
