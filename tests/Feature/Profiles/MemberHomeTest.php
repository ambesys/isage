<?php

use Illuminate\Support\Str;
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

it('offers "Edit profile" to the owner only', function () {
    $member = member();
    $url = route('profiles.show', profileOf($member)->username);

    // The page itself, without the "Me" menu, which has the same link for everyone who is signed in.
    $page = fn (string $address): string => Str::between($this->get($address)->assertOk()->getContent(), '<main', '</main>');

    $this->actingAs($member);
    expect($page($url))->toContain('Edit profile')
        ->and($page('/app/profile/preview?as=public'))->not->toContain('Edit profile');
    $this->actingAs(member());
    expect($page($url))->toContain(profileOf($member)->display_name)->not->toContain('Edit profile');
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

it('offers a ready-made LinkedIn post that links to the public profile, or else to the verification page', function () {
    settings()->set(['registration.open' => true]);
    $this->actingAs($user = issuedMember());
    $profile = IndividualProfile::query()->where('user_id', $user->id)->sole();
    foreach (['public', 'private'] as $visibility) {
        $profile->forceFill(['visibility' => $visibility])->save();
        $pass = $this->get('/app')->inertiaProps('pass');
        $link = $visibility === 'public' ? $pass['profile']['url'] : $pass['linkedin']['details']['Credential URL'];
        parse_str((string) parse_url($pass['linkedin']['post']['url'], PHP_URL_QUERY), $query);
        expect($query)->toBe(['url' => $link])->and($pass['linkedin']['post']['text'])->toContain($link)->toContain(url('/join'))->toContain(brand('name'));
    }
    settings()->set(['registration.open' => false]);
    expect($this->get('/app')->inertiaProps('pass')['linkedin']['post']['text'])->not->toContain('Join free');
});

it('suggests LinkedIn on Home at most three times, two weeks apart', function () {
    $this->freezeSecond();
    $member = issuedMember();
    $due = function () use ($member): bool {
        $answer = null;
        $this->actingAs($member)->get('/app')->assertOk()->assertInertia(function (AssertableInertia $p) use (&$answer) {
            $p->where('pass.linkedin.remind', function (bool $v) use (&$answer) {
                $answer = $v;

                return true;
            });
        });

        return (bool) $answer;
    };

    foreach (range(1, 3) as $time) {
        expect($due())->toBeTrue();
        $this->post('/app/membership/linkedin', ['answer' => 'shown'])->assertNoContent();
        // A second tab does not count again.
        $this->post('/app/membership/linkedin', ['answer' => 'shown'])->assertNoContent();
        expect($due())->toBeFalse()->and(membershipOf($member)->fresh()->linkedin_reminders)->toBe($time);
        $this->travel(13)->days();
        expect($due())->toBeFalse();
        $this->travel(1)->days();
    }
    expect($due())->toBeFalse();
});

it('never suggests LinkedIn again once the member says so', function () {
    $member = issuedMember();
    $other = issuedMember();

    $this->actingAs($member)->post('/app/membership/linkedin', ['answer' => 'end'])->assertNoContent();
    $this->travel(60)->days();
    $this->get('/app')->assertInertia(fn (AssertableInertia $p) => $p->where('pass.linkedin.remind', false));
    // Still there when they want it themselves, and other members are not affected.
    $this->get('/app/membership')->assertInertia(fn (AssertableInertia $p) => $p->has('pass.linkedin.url'));
    $this->actingAs($other)->get('/app')->assertInertia(fn (AssertableInertia $p) => $p->where('pass.linkedin.remind', true));

    $this->postJson('/app/membership/linkedin', ['answer' => 'something'])->assertUnprocessable();
});
