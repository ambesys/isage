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
        ->toBe(['Dashboard' => '/app', 'Directory' => 'directory-menu', 'Institutions' => '/institutions', 'Alerts' => '/app/notifications', 'Me' => 'me-menu']);
});
