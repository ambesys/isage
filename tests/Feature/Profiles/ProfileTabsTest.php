<?php

use Inertia\Testing\AssertableInertia;
use Modules\Identity\Models\UserConsent;
use Modules\Platform\Http\Middleware\HandleInertiaRequests;
use Modules\Profiles\Models\AcademicQualification;
use Modules\Profiles\Services\ProfileCompleteness;
use Modules\Profiles\Services\ProfileEditor;
use Modules\Profiles\Support\ProfileSections;
use Modules\Verification\Enums\ClaimType;
use Modules\Verification\Models\VerificationRequest;

beforeEach(function () {
    $this->user = member();
});

it('sends every old address to its new place, for good', function (string $old, string $new) {
    $this->actingAs($this->user)->get($old)->assertStatus(301)->assertRedirect(url($new));
    $this->followingRedirects()->get($old)->assertOk();
})->with([
    ['/app/profile', '/app/profile/edit'],
    ['/app/profile/basics', '/app/profile/edit'],
    ['/app/profile/linked-ids', '/app/profile/edit/links'],
    ['/app/profile/affiliations?add=affiliations', '/app/profile/edit/affiliations?add=affiliations'],
    ...array_map(fn (string $s) => ["/app/profile/{$s}", "/app/profile/edit/{$s}"], ['contact', 'experience', 'qualifications', 'certifications', 'awards', 'memberships', 'links', 'projects', 'patents', 'theses']),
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
    foreach (['publications', 'verification'] as $tab) {
        $this->get("/app/profile/{$tab}")->assertRedirect('/login');
    }
});

it('gives every section one place, and every place exists', function () {
    $this->actingAs($this->user);
    foreach (array_keys(ProfileSections::SECTIONS) as $section) {
        $page = $this->followingRedirects()->get(ProfileSections::editUrl($section))->assertOk();
        if ($section !== 'publications') {
            $page->assertSee('data-open="'.url('/app/profile/panel/'.$section).'"', false);
        }
    }
    foreach (app(ProfileCompleteness::class)->checklist(profileOf($this->user)) as $item) {
        $this->followingRedirects()->get($item['href'])->assertOk()->assertSee('data-open=', false);
    }
});

it('leaves the member area with a full visit, and opens a popup only when asked and only for the owner', function () {
    $url = profileOf($this->user)->publicUrl();
    $this->get('/app/profile/edit')->assertRedirect('/login');
    $this->actingAs($this->user)->get('/app/profile/edit')->assertRedirect($url);
    $this->get('/app/profile/edit/photo', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())])->assertStatus(409)->assertHeader('X-Inertia-Location', $url.'?edit=photo');
    $this->get('/app/profile/edit/nonsense')->assertNotFound();

    $this->get($url)->assertDontSee('data-open=', false);
    $this->get($url.'?edit=nonsense')->assertOk()->assertDontSee('data-open=', false);
    $this->get($url.'?edit[]=photo')->assertOk()->assertDontSee('data-open=', false);
    $this->actingAs(member())->get($url.'?edit=photo')->assertOk()->assertDontSee('data-open=', false);
});

it('works for a member whose profile nobody else can open', function () {
    profileOf($this->user)->forceFill(['visibility' => 'private'])->save();
    $this->actingAs($this->user)->followingRedirects()->get('/app/profile/edit/photo')->assertOk()->assertSee('data-open=', false);
});

it('shows the meter beside every tab, and nowhere else', function () {
    foreach (['publications', 'verification'] as $tab) {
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

    $item = AcademicQualification::query()->where('user_id', $this->user->id)->sole();
    $this->actingAs($this->user)->get('/app/profile/panel/qualifications')->assertInertia(fn (AssertableInertia $p) => $p
        ->where('section.check', 'degree')->has('section.items', 1)->where('section.items.0.badges', []));
    $this->get('/app/profile/panel/awards')->assertInertia(fn (AssertableInertia $p) => $p->where('section.check', null));

    // Also beside the entry on the profile itself, for the member only.
    $link = e(route('app.verification.create', ['type' => 'degree', 'target' => $item->ulid]));
    $url = profileOf($this->user)->publicUrl();
    $this->get($url)->assertSee($link, false);
    $this->get('/app/profile/preview?as=public')->assertDontSee('Ask for a check');
    $this->actingAs(member())->get($url)->assertSee('PhD')->assertDontSee('Ask for a check');
});

it('saves who sees the profile together with the sections', function () {
    $this->actingAs($this->user)->put('/app/profile/visibility', ['visibility' => 'members', 'sections' => ['awards' => 'private']])->assertSessionHasNoErrors();
    expect(profileOf($this->user)->fresh()->visibility->value)->toBe('members');
    $this->get('/app/settings/privacy')->assertInertia(fn (AssertableInertia $p) => $p->where('visibility', 'members')
        ->where('sections', fn ($s) => collect($s)->firstWhere('key', 'awards')['visibility'] === 'private'));

    $this->put('/app/profile/visibility', ['visibility' => 'everyone', 'sections' => ['awards' => 'private']])->assertSessionHasErrors('visibility');
    $this->put('/app/profile/basics', ['headline' => 'Chemist'])->assertSessionHasNoErrors();
    expect(profileOf($this->user)->fresh()->visibility->value)->toBe('members');
});

it('shows every privacy choice on one page', function () {
    $this->actingAs($this->user)->get('/app/settings/privacy')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('App/Settings/Privacy')
        ->where('visibility', 'public')->has('sections.0.edit_url')->has('blocked', 0)
        ->where('preferences', fn ($p) => collect($p)->keys()->sort()->values()->all() === ['accepts_connection_requests', 'indexing_opt_in', 'open_to_expert_requests', 'open_to_review', 'show_in_directories', 'thank_publicly']));
});

it('keeps the other choices when one page saves its own', function () {
    $this->actingAs($this->user)->put('/app/settings/privacy', ['indexing_opt_in' => true, 'show_in_directories' => true, 'open_to_review' => true])->assertSessionHasNoErrors();
    $consents = UserConsent::query()->where('user_id', $this->user->id)->count();
    $this->put('/app/settings/privacy', ['accepts_connection_requests' => false])->assertSessionHasNoErrors();

    expect($this->user->preferences()->sole()->only(['indexing_opt_in', 'show_in_directories', 'open_to_review', 'accepts_connection_requests']))
        ->toBe(['indexing_opt_in' => true, 'show_in_directories' => true, 'open_to_review' => true, 'accepts_connection_requests' => false])
        ->and(UserConsent::query()->where('user_id', $this->user->id)->count())->toBe($consents);
});
