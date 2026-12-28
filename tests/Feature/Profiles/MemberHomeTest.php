<?php

use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Profiles\Models\AcademicQualification;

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
