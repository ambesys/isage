<?php

use Inertia\Testing\AssertableInertia;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Profiles\Models\AcademicQualification;
use Modules\Profiles\Models\IndividualProfile;

it('shows the member their own card, steps and recent activity', function () {
    $member = issuedMember();
    (new AcademicQualification)->forceFill(['user_id' => $member->id, 'degree_level' => 'doctorate', 'degree_name' => 'PhD'])->save();
    $member->notify(new PlatformNotice('organization_update', 'Something happened', ['Details here.']));
    member()->notify(new PlatformNotice('organization_update', 'Not yours', ['Private.']));

    $this->actingAs($member)->get('/app')->assertOk()->assertDontSee('Not yours')->assertInertia(fn (AssertableInertia $p) => $p
        ->where('card.email_confirmed', true)
        ->where('card.badges', [])
        ->where('unverifiedItem', 'PhD')
        ->where('activity', fn ($a) => collect($a)->contains('title', 'Something happened'))
        ->where('checklist', fn ($c) => collect($c)->every(fn ($i) => str_starts_with($i['href'], '/app/profile'))));
});

it('shows the box "My membership" on the profile to the owner only', function () {
    $member = issuedMember();
    $url = route('profiles.show', profileOf($member)->username);
    $certificate = membershipOf($member)->currentCertificate;

    $this->get($url)->assertOk()->assertDontSee('My membership')->assertDontSee('Only you see this');
    $this->actingAs(issuedMember())->get($url)->assertOk()->assertDontSee('My membership')->assertDontSee('/app/membership/popup');
    $this->actingAs($member)->get($url)->assertOk()->assertSee('My membership')->assertSee(membershipOf($member)->displayId())
        ->assertSee(route('app.membership.certificates.download', $certificate->ulid))->assertSee('Add to LinkedIn')->assertSee('Share a post');
    $this->get('/app/profile/preview?as=public')->assertOk()->assertDontSee('My membership');

    foreach (['linkedin', 'post'] as $kind) {
        $this->get('/app/membership/popup/'.$kind)->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertInertia(fn (AssertableInertia $p) => $p->component('App/Membership/Popup')->where('kind', $kind)->has('pass.linkedin.post.text'));
    }
    membershipOf($member)->forceFill(['status' => 'suspended'])->save();
    $this->get('/app/membership/popup/post')->assertNotFound();
    $this->get($url)->assertSee('My membership')->assertDontSee('Share a post');
});

it('never shows the member ID on a public profile', function () {
    $member = issuedMember();
    $id = membershipOf($member)->displayId();

    $this->get(route('profiles.show', profileOf($member)->username))->assertOk()->assertDontSee($id)->assertDontSee(str_replace('-', '', $id));
});

it('puts the ID, certificate, card and photo of the member on Home and on the membership page', function (string $page) {
    Storage::fake('local');
    Storage::fake('public');
    $member = issuedMember(['name' => 'Mia Member']);
    $membership = membershipOf($member);
    $profile = profileOf($member);

    $this->actingAs($member)->get($page)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('pass.name', 'Mia Member')
        ->where('pass.profile', ['url' => $profile->publicUrl(), 'visibility' => $profile->visibility->value, 'photo_url' => null])
        ->where('pass.public_id', $membership->displayId())
        ->where('pass.status', 'active')
        ->where('pass.has_card', true)
        ->where('pass.certificate_ulid', $membership->currentCertificate?->ulid)
        ->has('pass.seal_url'));

    $this->post('/app/profile/photo', ['photo' => fakePng()])->assertSessionHasNoErrors();
    $this->get($page)->assertInertia(fn (AssertableInertia $p) => $p->where('pass.profile.photo_url', $profile->fresh()->photo->url()));
})->with(['/app', '/app/membership']);

it('offers no card on Home while the membership is suspended', function () {
    $member = issuedMember();
    membershipOf($member)->forceFill(['status' => 'suspended'])->save();

    $this->actingAs($member)->get('/app')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('pass.status', 'suspended')->where('pass.status_label', 'Inactive')->where('pass.has_card', false));
});

it('tells the panel when nobody else can open the profile', function () {
    $member = issuedMember();
    profileOf($member)->forceFill(['hidden_at' => now()])->save();

    $this->actingAs($member)->get('/app')->assertInertia(fn (AssertableInertia $p) => $p->where('pass.profile.visibility', 'private'));
});

it('offers "Add to LinkedIn" with the certificate, by page number, or by name without one', function () {
    Storage::fake('local');
    $member = issuedMember();
    $certificate = membershipOf($member)->currentCertificate;
    $link = function () use ($member): array {
        $pass = $this->actingAs($member)->get('/app')->assertOk()->inertiaProps('pass');
        parse_str((string) parse_url($pass['linkedin']['url'], PHP_URL_QUERY), $query);

        return [$pass, $query];
    };

    settings()->set(['membership.linkedin_page_id' => '']);
    [$pass, $query] = $link();
    expect($pass['linkedin']['url'])->toStartWith('https://www.linkedin.com/profile/add?')
        ->and($query)->toBe([
            'startTask' => 'CERTIFICATION_NAME', 'name' => brand('name').' Membership', 'organizationName' => brand('name'),
            'issueYear' => (string) $certificate->issued_at->year, 'issueMonth' => (string) $certificate->issued_at->month,
            'certUrl' => url('/verify/'.$certificate->public_id), 'certId' => $certificate->displayId(),
        ])
        ->and($pass['linkedin']['details']['Credential ID'])->toBe($certificate->displayId())
        ->and($pass['verify_url'])->toEndWith('/verify/'.membershipOf($member)->public_id);

    settings()->set(['membership.linkedin_page_id' => '12345']);
    [, $query] = $link();
    expect($query)->toHaveKey('organizationId', '12345')->not->toHaveKey('organizationName');

    membershipOf($member)->forceFill(['status' => 'suspended'])->save();
    expect($this->get('/app')->inertiaProps('pass')['linkedin'])->toBeNull();
});

it('offers a ready-made post that links to the public profile, or else to the verification page', function () {
    settings()->set(['registration.open' => true]);
    $this->actingAs($user = issuedMember());
    $profile = IndividualProfile::query()->where('user_id', $user->id)->sole();
    foreach (['public', 'private'] as $visibility) {
        $profile->forceFill(['visibility' => $visibility])->save();
        $pass = $this->get('/app')->inertiaProps('pass');
        $link = $visibility === 'public' ? $pass['profile']['url'] : $pass['linkedin']['details']['Credential URL'];
        expect($pass['linkedin']['post']['url'])->toBe($link)->and($pass['linkedin']['post']['short'])->toEndWith($link)->and($pass['linkedin']['post']['text'])->toContain($link)->toContain(url('/join'))->toContain(brand('name'));
    }
    settings()->set(['registration.open' => false]);
    expect($this->get('/app')->inertiaProps('pass')['linkedin']['post']['text'])->not->toContain('Join free');
});

it('suggests LinkedIn and a post on Home, each at most three times and never together', function () {
    $this->freezeSecond();
    $member = issuedMember();
    $due = fn (): ?string => $this->actingAs($member)->get('/app')->assertOk()->inertiaProps('pass')['linkedin']['prompt'];
    $shown = function (string $kind): void {
        // A second tab does not count again.
        foreach (range(1, 2) as $tab) {
            $this->post('/app/membership/prompts', ['kind' => $kind, 'answer' => 'shown'])->assertNoContent();
        }
    };

    $seen = [];
    foreach (range(0, 90) as $day) {
        if ($kind = $due()) {
            $seen[$day] = $kind;
            $shown($kind);
            expect($due())->toBeNull();
        }
        $this->travel(1)->days();
    }
    expect($seen)->toBe([0 => 'linkedin', 3 => 'post', 14 => 'linkedin', 17 => 'post', 28 => 'linkedin', 31 => 'post'])
        ->and(membershipOf($member)->fresh()->only(['linkedin_reminders', 'post_reminders']))->toBe(['linkedin_reminders' => 3, 'post_reminders' => 3]);
});

it('never suggests one of them again once the member says so', function () {
    $member = issuedMember();
    $other = issuedMember();

    $this->actingAs($member)->post('/app/membership/prompts', ['kind' => 'linkedin', 'answer' => 'end'])->assertNoContent();
    $this->travel(60)->days();
    $this->get('/app')->assertInertia(fn (AssertableInertia $p) => $p->where('pass.linkedin.prompt', 'post')->where('pass.linkedin.post_open', true));
    $this->post('/app/membership/prompts', ['kind' => 'post', 'answer' => 'end'])->assertNoContent();
    $this->get('/app')->assertInertia(fn (AssertableInertia $p) => $p->where('pass.linkedin.prompt', null)->where('pass.linkedin.post_open', false));
    // Still there when they want it themselves, and other members are not affected.
    $this->get('/app/membership')->assertInertia(fn (AssertableInertia $p) => $p->has('pass.linkedin.url'));
    $this->actingAs($other)->get('/app')->assertInertia(fn (AssertableInertia $p) => $p->where('pass.linkedin.prompt', 'linkedin'));

    $this->postJson('/app/membership/prompts', ['kind' => 'post', 'answer' => 'something'])->assertUnprocessable();
    $this->postJson('/app/membership/prompts', ['kind' => 'other', 'answer' => 'end'])->assertUnprocessable();
});
