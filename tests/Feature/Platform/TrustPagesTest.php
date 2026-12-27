<?php

use Modules\Identity\Models\AcademicRole;
use Modules\Platform\Http\Controllers\PageController;
use Modules\Platform\Pages\PageCatalog;
use Modules\Platform\Pages\PageTexts;
use Modules\Profiles\Services\ProfileCompleteness;

test('the leadership placeholder stays out of search engines until staff publish the names', function () {
    settings()->set(['seo.allow_indexing' => true]);
    app()->detectEnvironment(fn () => 'production');
    $this->get('/leadership')->assertOk()->assertSee('The names are not published yet')->assertSee('noindex,follow');
    $this->get('/accessibility')->assertDontSee('noindex');
    expect(PageController::indexable(app(PageTexts::class)))->toContain('accessibility', 'about')->not->toContain('leadership');

    app()->detectEnvironment(fn () => 'testing'); // production also asks staff for two-factor sign-in
    $this->actingAs(staff('super_admin'));
    $this->put('/admin/pages/leadership', [...PageCatalog::builtIn('leadership'), 'body' => 'Our director is A. Person.', 'revision' => 0])->assertSessionHasNoErrors();
    $this->get('/leadership')->assertSee('noindex,follow')->assertDontSee('A. Person');
    $this->post('/admin/pages/leadership/publish', ['revision' => 1])->assertSessionHasNoErrors();
    app()->detectEnvironment(fn () => 'production');
    $this->get('/leadership')->assertSee('A. Person')->assertDontSee('noindex');
    expect(PageController::indexable(app(PageTexts::class)))->toContain('leadership');
});

test('the membership page says there are no fees and gives the criteria in force', function () {
    settings()->set(['policy.min_age' => 18]);
    $this->get('/membership')->assertSee('no yearly fee')->assertSee('at least 18 years old')->assertSee('confirm their e-mail address');
});

test('the trust pages are easy to find', function () {
    $home = $this->get('/');
    foreach (['leadership', 'conflict-of-interest', 'accessibility', 'independent-scholars'] as $page) {
        $home->assertSee('href="'.url($page).'"', false);
    }
    foreach (['/join', '/membership', '/verification-policy'] as $page) {
        expect(substr_count($this->get($page)->getContent(), 'href="'.url('independent-scholars').'"'))->toBeGreaterThan(1);
    }
});

test('an independent researcher needs no institution for a complete profile', function () {
    $user = member();
    $step = fn () => collect(app(ProfileCompleteness::class)->checklist(profileOf($user)))->firstWhere('key', 'affiliation')['done'];
    $user->academicRoles()->detach();
    expect($step())->toBeFalse();
    $user->academicRoles()->attach(AcademicRole::query()->where('code', 'independent_researcher')->value('id'), ['is_primary' => true]);
    expect($step())->toBeTrue();
});
