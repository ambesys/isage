<?php

use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Models\ProfileContact;
use Modules\Profiles\Models\ProfileSectionVisibility;
use Modules\Shared\Enums\Visibility;

beforeEach(function () {
    $this->owner = member(['email' => 'owner-private@example.org'], ['headline' => 'Professor of Chemistry', 'bio' => 'Bio text visible to the public.']);
    $this->profile = profileOf($this->owner);
    $this->url = '/profile/'.$this->profile->username;

    $affiliation = new OrganizationAffiliation(['position_title' => 'Associate Professor', 'organization_name_text' => 'Example Institute', 'is_current' => true]);
    $affiliation->user_id = $this->owner->id;
    $affiliation->save();

    $contact = new ProfileContact(['type' => 'phone', 'value' => '+31 555 0100']);
    $contact->user_id = $this->owner->id;
    $contact->save();
});

function setSection($profile, string $section, string $visibility): void
{
    ProfileSectionVisibility::set($profile->id, $section, Visibility::from($visibility));
}

it('shows a public profile to visitors, server-rendered', function () {
    $this->get($this->url)
        ->assertOk()
        ->assertSee('Ada Lovelace')
        ->assertSee('Professor of Chemistry')
        ->assertSee('Associate Professor')
        ->assertSee('<link rel="canonical" href="'.url($this->url).'">', false);
});

it('never shows the account e-mail, and hides contact details by default', function () {
    $this->get($this->url)
        ->assertDontSee('owner-private@example.org')
        ->assertDontSee('+31 555 0100');
});

it('applies section visibility per viewer', function (string $level, bool $guest, bool $member, bool $owner) {
    setSection($this->profile, 'affiliations', $level);
    $viewerMember = member();

    $check = fn ($response, bool $visible) => $visible ? $response->assertSee('Associate Professor') : $response->assertDontSee('Associate Professor');

    $check($this->get($this->url), $guest);
    $check($this->actingAs($viewerMember)->get($this->url), $member);
    $check($this->actingAs($this->owner)->get($this->url), $owner);
})->with([
    'public' => ['public', true, true, true],
    'members only' => ['members', false, true, true],
    'connections only (no connections yet)' => ['connections', false, false, true],
    'private' => ['private', false, false, true],
]);

it('returns 404 rather than 403 for profiles the viewer may not see', function () {
    $this->profile->update(['visibility' => 'members']);
    $this->get($this->url)->assertNotFound();
    $this->actingAs(member())->get($this->url)->assertOk();

    $this->profile->update(['visibility' => 'private']);
    $this->actingAs(member())->get($this->url)->assertNotFound();
    $this->actingAs($this->owner)->get($this->url)->assertOk();
});

it('hides profiles of suspended or unverified accounts', function () {
    $this->owner->forceFill(['status' => 'suspended'])->save();
    $this->get($this->url)->assertNotFound();

    $this->owner->forceFill(['status' => 'active', 'email_verified_at' => null])->save();
    $this->get($this->url)->assertNotFound();
});

it('treats members with an unverified e-mail as visitors', function () {
    setSection($this->profile, 'affiliations', 'members');
    $this->actingAs(member(['email_verified_at' => null]))->get($this->url)->assertDontSee('Associate Professor');
});

it('keeps profiles out of search engines unless the member opts in', function () {
    $this->get($this->url)->assertSee('<meta name="robots" content="noindex,follow">', false);
});

it('previews the profile exactly as a visitor would see it', function () {
    setSection($this->profile, 'affiliations', 'members');

    $this->actingAs($this->owner)->get('/app/profile/preview?as=public')
        ->assertOk()->assertSee('Preview:')->assertDontSee('Associate Professor');
    $this->actingAs($this->owner)->get('/app/profile/preview?as=member')
        ->assertOk()->assertSee('Associate Professor');
});

it('returns 404 for unknown usernames', function () {
    $this->get('/profile/no-such-person')->assertNotFound();
});
