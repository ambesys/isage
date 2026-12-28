<?php

use Inertia\Testing\AssertableInertia;
use Modules\Identity\Models\UserConsent;
use Modules\Profiles\Models\AcademicQualification;
use Modules\Profiles\Services\ProfileCompleteness;
use Modules\Profiles\Services\ProfileEditor;
use Modules\Profiles\Support\ProfileSections;
use Modules\Verification\Enums\ClaimType;
use Modules\Verification\Models\VerificationRequest;

beforeEach(function () {
    $this->user = member();
});

it('sends every old address to its new tab, for good', function (string $old, string $new) {
    $this->actingAs($this->user)->get($old)->assertStatus(301)->assertRedirect(url($new));
    $this->followingRedirects()->get($old)->assertOk();
})->with([
    ['/app/profile', '/app/profile/basics'],
    ['/app/profile/contact', '/app/profile/basics#contact'],
    ['/app/profile/experience', '/app/profile/affiliations#experience'],
    ['/app/profile/qualifications', '/app/profile/affiliations#qualifications'],
    ['/app/profile/certifications', '/app/profile/affiliations#certifications'],
    ['/app/profile/awards', '/app/profile/affiliations#awards'],
    ['/app/profile/memberships', '/app/profile/affiliations#memberships'],
    ['/app/profile/links', '/app/profile/linked-ids'],
    ['/app/profile/projects', '/app/profile/publications#projects'],
    ['/app/profile/patents', '/app/profile/publications#patents'],
    ['/app/profile/theses', '/app/profile/publications#theses'],
    ['/app/publications', '/app/profile/publications'],
    ['/app/publications/manual', '/app/profile/publications/new'],
    ['/app/verification', '/app/profile/verification'],
    ['/app/verification/new?type=degree&target=abc', '/app/profile/verification/new?target=abc&type=degree'],
]);

it('keeps the number in the old address of one request', function () {
    $degree = tap((new AcademicQualification)->forceFill(['user_id' => $this->user->id, 'degree_level' => 'doctorate', 'degree_name' => 'PhD']))->save();
    $this->actingAs($this->user)->post('/app/verification', ['claim_type' => 'degree', 'target' => $degree->ulid, 'files' => [fakePdf()]])->assertSessionHasNoErrors();
    $request = VerificationRequest::query()->sole();

    $this->get("/app/verification/{$request->ulid}")->assertStatus(301)->assertRedirect("/app/profile/verification/{$request->ulid}");
    $this->get('/app/publications/01abc/edit')->assertRedirect('/app/profile/publications/01abc/edit');
    $this->actingAs(member())->get("/app/profile/verification/{$request->ulid}")->assertNotFound();
});

it('asks visitors to sign in on every tab', function () {
    foreach (['basics', 'affiliations', 'linked-ids', 'publications', 'visibility', 'verification'] as $tab) {
        $this->get("/app/profile/{$tab}")->assertRedirect('/login');
    }
});

it('gives every section one place, and every place exists', function () {
    foreach (array_keys(ProfileSections::SECTIONS) as $section) {
        $this->actingAs($this->user)->get(ProfileSections::editUrl($section))->assertOk();
    }
    $listed = [...ProfileSections::TABS['affiliations'], ...ProfileSections::TABS['publications'], 'links', 'contact'];
    expect($listed)->toEqualCanonicalizing(array_keys(ProfileSections::items()));

    foreach (app(ProfileCompleteness::class)->checklist(profileOf($this->user)) as $item) {
        $this->get($item['href'])->assertOk();
    }
});

it('shows the meter beside every tab, and nowhere else', function () {
    foreach (['basics', 'affiliations', 'linked-ids', 'publications', 'visibility', 'verification'] as $tab) {
        $this->actingAs($this->user)->get("/app/profile/{$tab}")->assertInertia(fn (AssertableInertia $p) => $p->has('profileProgress.score')->has('profileProgress.missing.0.href')->where('verificationWaiting', 0));
    }
    $this->get('/app/membership')->assertInertia(fn (AssertableInertia $p) => $p->where('profileProgress', null));
});

it('offers the right kind of check beside each entry, until it has a badge', function () {
    foreach (ProfileEditor::CHECKS as $section => $type) {
        expect(ClaimType::from($type)->profileSection())->toBe($section);
    }
    (new AcademicQualification)->forceFill(['user_id' => $this->user->id, 'degree_level' => 'doctorate', 'degree_name' => 'PhD'])->save();
    (new AcademicQualification)->forceFill(['user_id' => member()->id, 'degree_level' => 'doctorate', 'degree_name' => 'Not mine'])->save();

    $this->actingAs($this->user)->get('/app/profile/affiliations')->assertInertia(fn (AssertableInertia $p) => $p
        ->has('sections', 6)->where('sections.2.key', 'qualifications')->where('sections.2.check', 'degree')
        ->has('sections.2.items', 1)->where('sections.2.items.0.badges', [])->where('sections.4.check', null));
});

it('saves who sees the profile together with the sections', function () {
    $this->actingAs($this->user)->put('/app/profile/visibility', ['visibility' => 'members', 'sections' => ['awards' => 'private']])->assertSessionHasNoErrors();
    expect(profileOf($this->user)->fresh()->visibility->value)->toBe('members');
    $this->get('/app/profile/visibility')->assertInertia(fn (AssertableInertia $p) => $p->where('visibility', 'members')
        ->where('sections', fn ($s) => collect($s)->firstWhere('key', 'awards')['visibility'] === 'private'));

    $this->put('/app/profile/visibility', ['visibility' => 'everyone', 'sections' => ['awards' => 'private']])->assertSessionHasErrors('visibility');
    $this->put('/app/profile/basics', ['headline' => 'Chemist'])->assertSessionHasNoErrors();
    expect(profileOf($this->user)->fresh()->visibility->value)->toBe('members');
});

it('keeps the other choices when one page saves its own', function () {
    $this->actingAs($this->user)->put('/app/settings/privacy', ['indexing_opt_in' => true, 'show_in_directories' => true, 'open_to_review' => true])->assertSessionHasNoErrors();
    $consents = UserConsent::query()->where('user_id', $this->user->id)->count();
    $this->put('/app/settings/privacy', ['accepts_connection_requests' => false])->assertSessionHasNoErrors();

    expect($this->user->preferences()->sole()->only(['indexing_opt_in', 'show_in_directories', 'open_to_review', 'accepts_connection_requests']))
        ->toBe(['indexing_opt_in' => true, 'show_in_directories' => true, 'open_to_review' => true, 'accepts_connection_requests' => false])
        ->and(UserConsent::query()->where('user_id', $this->user->id)->count())->toBe($consents);
});
