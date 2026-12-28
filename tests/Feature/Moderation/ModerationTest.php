<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Modules\Identity\Enums\AccountStatus;
use Modules\Identity\Models\User;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Moderation\Models\ContentReport;
use Modules\Moderation\Models\ModerationCase;
use Modules\Moderation\Services\ModerationPersonalData;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Platform\Models\AuditLog;

beforeEach(function () {
    $person = fn (string $name): User => issuedMember([], ['display_name' => $name, 'given_name' => $name, 'family_name' => null, 'headline' => "Headline {$name}", 'bio' => "Bio {$name}", 'visibility' => 'public']);
    [$this->ada, $this->ben, $this->cem] = array_map($person, ['Adabel', 'Benedikt', 'Cemile']);
    $this->admin = staff();
    Notification::fake();
    $this->report = fn (User $by, User $whom, string $reason = 'spam') => $this->actingAs($by)->post('/app/report/'.profileOf($whom)->username, ['reason' => $reason, 'details' => 'Sells authorship in the headline.']);
    $this->decide = fn (User $staff, string $outcome) => $this->actingAs($staff)->post('/admin/moderation/'.ModerationCase::query()->latest('id')->value('ulid').'/decide',
        ['outcome' => $outcome, 'reason' => 'spam', 'member_note' => 'Remove the advertisement.', 'internal_note' => 'Second time.']);
    $this->told = fn (User $user, string $title) => Notification::assertSentTo($user, PlatformNotice::class, fn (PlatformNotice $n) => $n->title() === $title);
    $this->act = fn (User $staff, string $what, array $data) => $this->actingAs($staff)->post('/admin/moderation/'.ModerationCase::query()->latest('id')->value('ulid')."/{$what}", $data);
    $this->appeal = fn (User $user) => $this->actingAs($user)->post('/app/decisions/'.ModerationCase::query()->latest('id')->value('ulid').'/appeal', ['statement' => 'The headline was a quotation from my book.']);
});

it('collects all reports about a member in one case and tells staff', function () {
    $this->actingAs($this->ada)->get(profileOf($this->ben)->publicUrl())->assertOk()->assertSee('Report this member');
    $this->get('/app/report/'.profileOf($this->ben)->username)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('App/Report')->where('name', 'Benedikt'));

    ($this->report)($this->ada, $this->ben)->assertRedirect('/app')->assertSessionHasNoErrors();
    ($this->report)($this->ada, $this->ben)->assertSessionHasErrors('details');
    ($this->report)($this->cem, $this->ben, 'harassment')->assertSessionHasNoErrors();

    $case = ModerationCase::query()->sole();
    expect($case->is_urgent)->toBeTrue()->and($case->reports()->count())->toBe(2)
        ->and(ContentReport::query()->first()->snapshot)->toEqual(['name' => 'Benedikt', 'headline' => 'Headline Benedikt', 'about' => 'Bio Benedikt']);
    Notification::assertSentToTimes($this->admin, PlatformNotice::class, 1);
    Notification::assertNotSentTo($this->ben, PlatformNotice::class);
    expect(AuditLog::query()->where('action', 'like', 'moderation%')->count())->toBe(0);
});

it('refuses yourself, hidden profiles, visitors and empty reports', function () {
    ($this->report)($this->ada, $this->ada)->assertNotFound();
    profileOf($this->ben)->update(['visibility' => 'private']);
    ($this->report)($this->ada, $this->ben)->assertNotFound();
    $this->post('/app/report/'.profileOf($this->cem)->username, ['reason' => 'nonsense', 'details' => 'short'])->assertSessionHasErrors(['reason', 'details']);
    auth()->logout();
    $this->get(profileOf($this->cem)->publicUrl())->assertOk()->assertDontSee('Report this member');
    ($this->post('/app/report/'.profileOf($this->cem)->username))->assertRedirect('/login');
    expect(ModerationCase::query()->count())->toBe(0);
});

it('lets a member report someone they blocked, but not someone who blocked them', function () {
    $this->actingAs($this->ada)->post('/app/network/block/'.profileOf($this->ben)->username);
    $this->get('/app/settings/privacy')->assertInertia(fn (AssertableInertia $p) => $p->where('blocked.0.username', profileOf($this->ben)->username));
    $this->get('/app/report/'.profileOf($this->ben)->username)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('blocked', true));
    ($this->report)($this->ada, $this->ben)->assertRedirect('/app');
    ($this->report)($this->ben, $this->ada)->assertNotFound();
});

it('closes a case without action and tells only the member who reported', function () {
    ($this->report)($this->ada, $this->ben);
    ($this->decide)($this->admin, 'none')->assertRedirect('/admin/moderation')->assertSessionHasNoErrors();

    $case = ModerationCase::query()->sole();
    expect($case->outcome)->toBe('none')->and($case->member_note)->toBeNull()->and($case->reason)->toBeNull()->and($case->internal_note)->toBe('Second time.');
    ($this->told)($this->ada, 'We checked your report');
    Notification::assertNotSentTo($this->ben, PlatformNotice::class);
    $this->actingAs($this->ben)->get('/app/settings/account/decisions')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('decisions', 0));
    ($this->appeal)($this->ben)->assertNotFound();
    ($this->decide)($this->admin, 'warn')->assertSessionHasErrors('case');

    ($this->report)($this->ada, $this->ben)->assertSessionHasNoErrors(); // a new report opens a new case
    expect(ModerationCase::query()->count())->toBe(2);
});

it('warns a member without hiding the profile or naming who reported', function () {
    ($this->report)($this->ada, $this->ben);
    ($this->act)($this->admin, 'decide', ['outcome' => 'warn'])->assertSessionHasErrors(['reason', 'member_note']);
    ($this->decide)($this->admin, 'warn')->assertSessionHasNoErrors();

    Notification::assertSentTo($this->ben, PlatformNotice::class, fn (PlatformNotice $n) => $n->title() === 'A warning about your profile' && ! str_contains(implode(' ', $n->lines()), 'Adabel'));
    $this->actingAs($this->ben)->get('/app/settings/account/decisions')->assertOk()->assertDontSee('Adabel')->assertDontSee('Second time.')
        ->assertInertia(fn (AssertableInertia $p) => $p->where('decisions.0.note', 'Remove the advertisement.')->where('decisions.0.can_appeal', true));
    $this->actingAs($this->cem)->get(profileOf($this->ben)->publicUrl())->assertOk();
});

it('hides a profile everywhere until staff take it back', function () {
    $url = profileOf($this->ben)->publicUrl();
    $this->artisan('search:rebuild')->assertSuccessful();
    ($this->report)($this->ada, $this->ben);
    ($this->decide)($this->admin, 'hide')->assertSessionHasNoErrors();
    commitForSearch();

    $this->actingAs($this->cem)->get($url)->assertNotFound();
    $this->get('/educators')->assertOk()->assertDontSee('Benedikt')->assertSee('Cemile');
    $this->actingAs($this->admin)->get($url)->assertNotFound();
    $this->get('/admin/moderation/'.ModerationCase::query()->value('ulid'))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('member.about', 'Bio Benedikt')->where('member.url', null)->where('can.lift', true));
    $this->actingAs($this->ben)->get($url)->assertOk()->assertSee('Our staff hid your profile');
    $this->get('/app/profile/preview?as=member')->assertOk()->assertSee('Our staff hid your profile');
    $this->get('/app')->assertInertia(fn (AssertableInertia $p) => $p->where('profileHidden', true));

    ($this->act)($this->admin, 'lift', ['note' => 'The headline is fine now.'])->assertSessionHasNoErrors();
    ($this->act)($this->admin, 'lift', ['note' => 'The headline is fine now.'])->assertSessionHasErrors('case');
    ($this->told)($this->ben, 'We took our decision back');
    $this->actingAs($this->cem)->get($url)->assertOk();
    $this->get('/educators')->assertSee('Benedikt');
    ($this->appeal)($this->ben)->assertSessionHasErrors('statement');
});

it('suspends an account, and the member can still download data and appeal once', function () {
    ($this->report)($this->ada, $this->ben);
    ($this->decide)($this->admin, 'suspend')->assertSessionHasNoErrors();
    $ben = $this->ben->fresh();
    expect($ben->status)->toBe(AccountStatus::Suspended)->and(membershipOf($ben)->status)->toBe(MembershipStatus::Suspended);
    Notification::assertSentToTimes($ben, PlatformNotice::class, 1); // one message, not one per module
    ($this->told)($ben, 'Your account is suspended');

    ($this->report)($ben, $this->cem)->assertForbidden();
    expect($this->actingAs($ben)->post('/app/settings/data/export')->status())->not->toBe(403);
    ($this->appeal)($ben)->assertRedirect('/app/settings/account/decisions')->assertSessionHasNoErrors();
    ($this->appeal)($ben)->assertSessionHasErrors('statement');

    // The only person who can decide may also decide about the appeal.
    ($this->act)($this->admin, 'appeal', ['accept' => true, 'note' => 'It was a quotation indeed.'])->assertSessionHasNoErrors();
    expect($ben->fresh()->status)->toBe(AccountStatus::Active)->and(membershipOf($ben)->status)->toBe(MembershipStatus::Active)
        ->and(ModerationCase::query()->sole()->appeal->status)->toBe('accepted');
    ($this->told)($ben, 'We accepted your appeal');
});

it('gives an appeal to a colleague when there is one, and a rejected appeal is final', function () {
    $colleague = staff();
    ($this->report)($this->ada, $this->ben);
    ($this->decide)($this->admin, 'hide');
    ($this->appeal)($this->ben)->assertSessionHasNoErrors();

    ($this->act)($this->admin, 'appeal', ['accept' => false, 'note' => 'It is an advertisement.'])->assertSessionHasErrors('case');
    $this->actingAs($colleague)->get('/admin/moderation?show=appeals')->assertInertia(fn (AssertableInertia $p) => $p->has('cases.data', 1)->where('counts.appeals', 1));
    ($this->act)($colleague, 'appeal', ['accept' => false, 'note' => 'It is an advertisement.'])->assertSessionHasNoErrors();
    ($this->told)($this->ben, 'We did not accept your appeal');
    expect(profileOf($this->ben)->hidden_at)->not->toBeNull();
    ($this->appeal)($this->ben)->assertSessionHasErrors('statement');
});

it('keeps staff away from their own cases, their own reports and Super Administrators', function () {
    $colleague = staff();
    ($this->report)($this->ada, $this->admin);
    $this->actingAs($this->admin)->get('/admin/moderation')->assertInertia(fn (AssertableInertia $p) => $p->has('cases.data', 0)->where('counts.open', 0));
    $this->get('/admin/moderation/'.ModerationCase::query()->value('ulid'))->assertNotFound();
    ($this->decide)($this->admin, 'none')->assertNotFound();
    Notification::assertNotSentTo($this->admin, PlatformNotice::class);

    ($this->report)($colleague, $this->ben);
    ($this->decide)($colleague, 'hide')->assertSessionHasErrors('case');
    ($this->decide)($this->admin, 'hide')->assertSessionHasNoErrors();

    ($this->report)($this->ada, staff('super_admin'));
    ($this->decide)($this->admin, 'warn')->assertSessionHasErrors('case');
});

it('respects staff permissions', function () {
    ($this->report)($this->ada, $this->ben);
    $url = '/admin/moderation/'.ModerationCase::query()->value('ulid');
    $this->actingAs(staff('support_admin'))->get($url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('can.decide', false));
    $this->post($url.'/decide', ['outcome' => 'none'])->assertForbidden();
    $this->actingAs(staff('seo_manager'))->get($url)->assertForbidden();
    ($this->decide)(staff('content_moderator'), 'suspend')->assertSessionHasErrors('case');
    expect($this->ben->fresh()->isActive())->toBeTrue();
    $this->actingAs($this->ada)->get($url)->assertNotFound();
});

it('explains a suspension from the member page and restores it', function () {
    $url = "/admin/members/{$this->ben->ulid}/status";
    $this->actingAs($this->admin)->put($url, ['status' => 'suspended', 'reason' => 'Fake documents'])->assertSessionHasNoErrors();
    ($this->told)($this->ben, 'Your account is suspended');
    ($this->appeal)($this->ben->fresh())->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->put($url, ['status' => 'active', 'reason' => 'Documents were real'])->assertSessionHasNoErrors();

    $case = ModerationCase::query()->sole();
    expect($this->ben->fresh()->isActive())->toBeTrue()->and($case->stands())->toBeFalse()->and($case->appeal->status)->toBe('accepted');
    ($this->told)($this->ben, 'We took our decision back');
});

it('exports both sides without naming who reported, and cleans up with the account', function () {
    ($this->report)($this->ada, $this->ben);
    ($this->decide)($this->admin, 'warn');
    ($this->report)($this->ben, $this->cem);
    $data = app(ModerationPersonalData::class);
    expect($data->export($this->ada->id)['reports_sent'][0]['about'])->toBe('Benedikt')
        ->and($data->export($this->ben->id)['decisions_about_you'][0]['decision'])->toBe('Warning')
        ->and(json_encode($data->export($this->ben->id)))->not->toContain('Adabel')->not->toContain('Second time.');

    $data->anonymise($this->ben->id);
    expect(ModerationCase::query()->where('user_id', $this->ben->id)->count())->toBe(0)
        ->and(ContentReport::query()->sole()->reporter_id)->toBeNull();
});

it('deletes old closed cases, but not decisions that still apply', function () {
    foreach (['none', 'hide'] as $outcome) {
        ($this->report)($this->ada, $outcome === 'none' ? $this->ben : $this->cem);
        ($this->decide)($this->admin, $outcome);
    }
    ($this->report)($this->cem, $this->ben);
    $this->travel(25)->months();
    $this->artisan('moderation:purge')->assertSuccessful();
    expect(DB::table('moderation_cases')->orderBy('id')->pluck('outcome')->all())->toBe(['hide', null]);
});
