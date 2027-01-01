<?php

use Inertia\Testing\AssertableInertia;
use Modules\Profiles\Support\ProfileSections;

beforeEach(function () {
    $this->user = member();
    $this->page = '/profile/'.profileOf($this->user)->username;
});

it('shows the pencils and the empty parts to the member only', function () {
    $this->get($this->page)->assertDontSee('data-edit-part', false)->assertDontSee('data-profile-edit', false);
    $this->actingAs(member())->get($this->page)->assertDontSee('data-edit-part', false)->assertDontSee('Add to your profile');
    $this->actingAs($this->user)->get($this->page)->assertOk()->assertSee('data-profile-edit', false)->assertSee('Add to your profile')
        ->assertSee('/app/profile/panel/experience?add=experience', false)->assertDontSee('/panel/contact', false)->assertSee('/app/profile/panel/username', false);
    $this->get('/app/profile/preview?as=public')->assertOk()->assertDontSee('data-edit-part', false);
});

it('opens the form of every part, in a frame of our own pages only', function () {
    $this->actingAs($this->user);
    foreach (ProfileSections::panels() as $part) {
        $response = $this->get('/app/profile/panel/'.$part)->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('App/Profile/Panel')->where('part', $part));
        expect($response->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'")->not->toContain("frame-ancestors 'none'");
    }
    foreach (['publications', 'nonsense'] as $part) {
        $this->get('/app/profile/panel/'.$part)->assertNotFound();
    }
    $this->get('/app/profile/visibility')->assertHeader('X-Frame-Options', 'DENY');
});

it('needs a signed-in member', function () {
    $this->get('/app/profile/panel/experience')->assertRedirect('/login');
});
