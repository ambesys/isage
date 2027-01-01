<?php

use Illuminate\Support\Facades\File;
use Modules\Identity\Models\AcademicRole;
use Modules\Platform\Http\Controllers\PageController;
use Modules\Profiles\Services\ProfileCompleteness;

test('the leadership page gives roles and a contact address, and claims nobody', function () {
    settings()->set(['contact.public_email' => 'hello@example.org']);
    $this->get('/leadership')->assertOk()->assertSee('Membership office')->assertSee('hello@example.org')->assertSee('is not named here yet')
        ->assertSee('There are no advisory members yet')->assertDontSee('{operator}');
    expect(PageController::indexable())->toContain('accessibility', 'about', 'leadership');

    settings()->set(['policy.operator_name' => 'Tests Ltd', 'policy.operator_address' => '1 Test Street']);
    $this->get('/leadership')->assertSee('is operated by Tests Ltd, 1 Test Street')->assertDontSee('is not named here yet');
});

test('the conflict of interest page names the other businesses of the founder from the settings', function () {
    $this->get('/conflict-of-interest')->assertSee('This part is not complete yet')->assertSee('gives no publisher preferential treatment');
    settings()->set(['policy.founder_businesses' => 'Example <b>Press</b> and Example Labs']);
    $this->get('/conflict-of-interest')->assertSee('also operates Example <b>Press</b> and Example Labs.')->assertDontSee('not complete yet')
        ->assertDontSee('{founder_interests}')->assertSee('are handled by an independent reviewer when one is available')->assertSee('There are no entries yet')->assertDontSee('{founder_businesses}');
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

test('the page about getting involved promises nothing and leads to the right contact topic', function () {
    $html = $this->get('/get-involved')->assertOk()->assertSee('We do not run a volunteer programme yet')->assertDontSee('{brand}')->getContent();
    expect($this->get('/')->getContent())->toContain('href="'.url('get-involved').'"');

    // Every link on the page leads somewhere.
    preg_match_all('#<article.*?</article>#s', $html, $article);
    preg_match_all('#href="([^"\#]+)"#', $article[0][0], $links);
    expect(count($links[1]))->toBeGreaterThan(5);
    foreach (array_unique($links[1]) as $link) {
        $this->get(html_entity_decode($link))->assertOk();
    }

    expect($this->get('/contact?topic=help')->getContent())->toMatch('/<option value="help"\s+selected/');
    foreach (['/contact?topic=nonsense', '/contact?topic[]=help'] as $odd) {
        expect($this->get($odd)->assertOk()->getContent())->not->toContain(' selected');
    }
    $this->post('/contact', ['name' => 'V', 'email' => 'v@example.org', 'category' => 'help', 'subject' => 'Talks', 'body' => 'I could give a short online talk.'])->assertSessionHasNoErrors();
});

test('help and the legal pages open from every signed-in page', function () {
    $links = ['/help', '/contact', '/privacy', '/terms', '/accessibility'];
    $footer = file_get_contents(resource_path('js/components/SlimFooter.vue'));
    $public = $this->actingAs(member())->get('/')->getContent();
    foreach ($links as $link) {
        expect($footer)->toContain("'{$link}'")->and($public)->toContain('href="'.url($link).'"');
        $this->get($link)->assertOk();
    }

    // Every page behind the sign-in uses one of the two layouts, and both have the footer.
    foreach (['App', 'Admin'] as $layout) {
        expect(file_get_contents(resource_path("js/layouts/{$layout}Layout.vue")))->toContain('<SlimFooter');
    }
    foreach (File::allFiles(resource_path('js/pages')) as $page) {
        // The panel is a frame inside the member's profile page, which has the footer.
        if (! str_starts_with($page->getRelativePathname(), 'Dev/') && ! in_array($page->getRelativePathname(), ['App/Profile/Panel.vue', 'App/Membership/Popup.vue'], true)) {
            expect($page->getContents())->toMatch('/<((App|Admin)Layout|ProfileEditor|SettingsPage|OrgWorkspace)/', $page->getRelativePathname());
        }
    }
});

test('every link on the help page leads somewhere', function () {
    $html = $this->get('/help')->assertOk()->assertDontSee('{contact_email}')->assertDontSee('{id_label}')->getContent();
    preg_match_all('#<article.*?</article>#s', $html, $article);
    preg_match_all('#href="([^"\#]+)"#', $article[0][0], $links);
    $links = array_unique(array_map(html_entity_decode(...), $links[1]));
    expect(count($links))->toBeGreaterThan(15);

    [$private, $public] = collect($links)->reject(fn (string $link) => str_starts_with($link, 'mailto:'))->partition(fn (string $link) => str_contains($link, '/app/'));
    foreach ($public as $link) {
        expect($this->get($link)->status())->toBe(200, $link);
    }
    $this->actingAs(issuedMember())->withSession(['auth.password_confirmed_at' => time()]); // Security asks for the password first
    foreach ($private as $link) {
        expect($this->followingRedirects()->get($link)->status())->toBe(200, $link);
    }
});
