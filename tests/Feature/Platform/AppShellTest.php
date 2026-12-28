<?php

use Inertia\Testing\AssertableInertia;

it('gives visitors a top bar without member links', function () {
    $this->get('/')->assertOk()->assertSee('Join free')->assertDontSee('My account')->assertDontSee('/app/membership', false);
});

it('shows members their own ID and settings in the Me menu', function () {
    $member = issuedMember();
    $id = membershipOf($member)->displayId();

    $this->actingAs($member)->get('/')->assertOk()->assertSee($id)->assertSee('/app/settings/privacy', false)->assertDontSee('href="'.url('/admin').'"', false);
    $this->get('/app')->assertInertia(fn (AssertableInertia $p) => $p->where('memberId', $id));

    // Only ever the signed-in member's own ID.
    $this->actingAs(member())->get('/')->assertDontSee($id);
});

it('links to admin from the Me menu for staff only', function () {
    $this->actingAs(staff())->get('/about')->assertSee('href="'.url('/admin').'"', false);
});

it('builds the page contents from the headings', function () {
    $html = $this->get('/privacy')->assertSee('On this page')->getContent();

    preg_match_all('#<a href="\#([a-z0-9-]+)" class="block py-1#', $html, $links);
    expect($links[1])->toContain('what-we-collect', 'how-long-we-keep-it');
    foreach ($links[1] as $id) {
        expect(substr_count($html, '<h2 id="'.$id.'">'))->toBe(1);
    }
});
