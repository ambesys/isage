<?php

it('gives visitors a bottom bar with pages that exist, and marks the current one', function () {
    $html = $this->get('/verify')->assertOk()->getContent();

    expect(tabBar($html))->toBe(['Home' => '', 'Search' => '/search', 'Verify' => '/verify', 'Membership' => '/membership', 'Sign in' => '/login'])
        ->and(preg_match('#<nav aria-label="Shortcuts".*?</nav>#s', $html, $nav))->toBe(1)
        ->and(substr_count($nav[0], 'aria-current="page"'))->toBe(1);
    foreach (array_filter(tabBar($html)) as $path) {
        $this->get($path)->assertOk();
    }
});

it('gives signed-in members their own shortcuts on public pages', function () {
    expect(tabBar($this->actingAs(member())->get('/about')->assertOk()->getContent()))
        ->toBe(['Dashboard' => '/app', 'Members' => '/members', 'Organizations' => '/organizations', 'Alerts' => '/app/notifications', 'Me' => 'me-menu']);
});

it('opens the menu from the top bar on phones, for visitors and for members', function () {
    $button = '#<button type="button" popovertarget="directory-menu"[^>]*lg:hidden[^>]*>.*?<span class="sr-only">Menu</span>#s';

    expect(preg_match_all($button, $this->get('/about')->getContent()))->toBe(1)
        ->and(preg_match_all($button, $this->actingAs(member())->get('/about')->getContent()))->toBe(1);
});
