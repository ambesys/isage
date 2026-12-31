<?php

use Modules\Shared\Support\PublicId;

it('lists the kinds of members beside the filters, and the members-only list after signing in', function () {
    $this->get('/members')->assertOk()->assertSee('<nav aria-label="Lists"', false)
        ->assertSee(['All members', 'Educators', 'Collaboration requests'])->assertDontSee('Reviewers and experts');
    $this->actingAs(member())->get('/members')->assertOk()->assertSee('Reviewers and experts');
});

it('has no members page when both lists are closed, and only the open list otherwise', function () {
    $role = fn () => $this->get('/members')->assertOk()->getContent();
    expect($role())->toContain('value="phd_scholar"', 'value="lecturer"');

    settings()->set(['directories.researchers' => false]);
    expect($role())->not->toContain('value="phd_scholar"')->toContain('value="lecturer"');

    settings()->set(['directories.educators' => false]);
    $this->get('/members')->assertNotFound();
    $this->get('/about')->assertOk()->assertDontSee('href="'.url('/members').'"', false);
});

it('shows a sample check that cannot be mistaken for a real one', function () {
    $this->get('/verify/SAMPLE')->assertOk()->assertSee(['Sample, not a real certificate', 'Sample Member'])->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get('/')->assertSee('href="'.route('verify.show', 'SAMPLE').'"', false);

    expect(PublicId::kindOf('SAMPLE'))->toBeNull();
    $this->assertDatabaseCount('certificate_verifications', 0);
});
