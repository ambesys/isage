<?php

use Inertia\Testing\AssertableInertia;

/** @return array<string, string> label => address inside one menu of a public page */
function menuLinks(string $html, string $id): array
{
    $menu = new DOMDocument;
    @$menu->loadHTML('<?xml encoding="utf-8">'.$html);
    $links = [];
    foreach ((new DOMXPath($menu))->query("//*[@id='{$id}']//a") as $a) {
        $links[trim($a->textContent)] = str_replace(url('/'), '', $a->getAttribute('href'));
    }

    return $links;
}

it('shows members the same menus on public pages and in the member area', function () {
    $user = member();
    $html = $this->actingAs($user)->get('/about')->assertOk()->getContent();
    $me = menuLinks($html, 'me-menu');
    $directory = menuLinks($html, 'directory-menu');

    expect(array_keys($me))->toBe(['My profile', 'Membership & certificates', 'My network', 'Organizations I manage', 'Privacy & settings', 'Help & support'])
        ->and($me['My profile'])->toBe('/app/profile/edit')
        ->and($directory)->toHaveKeys(['Members', 'Researchers', 'Educators', 'Reviewers and experts', 'Publications']);

    $this->get('/app')->assertInertia(fn (AssertableInertia $p) => $p
        ->where('nav.me', fn ($groups) => collect($groups)->flatten(1)->pluck('href', 'label')->all() === $me)
        ->where('nav.directory', fn ($groups) => collect($groups)->flatten(1)->pluck('href', 'label')->all() === array_diff_key($directory, ['Organizations' => 1, 'Membership' => 1, 'About' => 1]))
        ->where('nav.home.active', true)->where('nav.meActive', false)
        ->where('profileUrl', profileOf($user)->publicUrl()));

    foreach ([...$me, ...$directory] as $href) {
        $this->followingRedirects()->get($href)->assertOk();
    }
});

it('offers the staff area to staff only', function () {
    expect(menuLinks($this->actingAs(staff('super_admin'))->get('/about')->getContent(), 'me-menu')['Staff area'] ?? null)->toBe('/admin')
        ->and(menuLinks($this->actingAs(member())->get('/about')->getContent(), 'me-menu'))->not->toHaveKey('Staff area');
});

it('gives visitors no Me menu and no members-only list', function () {
    $html = $this->get('/about')->assertOk()->assertDontSee('id="me-menu"', false)->getContent();

    expect(menuLinks($html, 'directory-menu'))->toHaveKeys(['Researchers', 'Organizations', 'Membership', 'About', 'Sign in'])
        ->not->toHaveKey('Reviewers and experts');
});

it('leaves closed lists out, and opens the next kind of organization', function () {
    settings()->set(['directories.researchers' => false, 'directories.organizations' => false]);
    $html = $this->actingAs(member())->get('/universities')->assertOk()->getContent();

    expect(menuLinks($html, 'directory-menu'))->not->toHaveKey('Researchers')->toHaveKeys(['Members', 'Educators'])
        ->and(tabBar($html)['Universities'])->toBe('/universities')
        ->and($html)->toContain('href="'.url('/journals').'"')->not->toContain('href="'.url('/organizations').'"');
});

it('marks where the member is', function (string $path, string $place) {
    $this->actingAs(member())->get($path)->assertInertia(fn (AssertableInertia $p) => $p
        ->where('nav.meActive', true)->where('nav.home.active', false)
        ->where('nav.me', fn ($groups) => collect($groups)->flatten(1)->where('active', true)->pluck('label')->all() === [$place]));
})->with([
    ['/app/profile/publications', 'My profile'],
    ['/app/settings/privacy', 'Privacy & settings'],
    ['/app/profile/verification', 'My profile'],
    ['/app/network/connections', 'My network'],
    ['/app/organizations', 'Organizations I manage'],
    ['/app/settings/data', 'Privacy & settings'],
]);

it('keeps the public places in the menu after signing in, and calls the private start page Dashboard', function () {
    $top = function (string $html): array {
        $page = new DOMDocument;
        @$page->loadHTML('<?xml encoding="utf-8">'.$html);

        return array_map(fn ($a) => trim($a->textContent), iterator_to_array((new DOMXPath($page))->query("//header//nav[@aria-label='Primary']//a")));
    };
    $visitor = $this->get('/about')->getContent();
    $member = $this->actingAs(member())->get('/about')->assertSee('href="'.url('/app').'"', false)->getContent();

    expect($top($visitor))->toBe(['Members', 'Organizations', 'Publications', 'Membership', 'About'])->and($top($member))->toBe($top($visitor))
        ->and(menuLinks($member, 'directory-menu'))->toHaveKeys(['Organizations', 'Membership', 'About'])->not->toHaveKey('Sign in');
    $this->get('/app')->assertInertia(fn (AssertableInertia $p) => $p->where('nav.home.label', 'Dashboard')->where('nav.about.0.href', '/membership')->where('nav.about.1.href', '/about'));
});
