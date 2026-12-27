<?php

/** @return array<string, string> label => path, from the bar at the bottom of the page */
function tabBar(string $html): array
{
    preg_match('#<nav aria-label="Shortcuts".*?</nav>#s', $html, $nav);
    preg_match_all('#<a href="'.preg_quote(url('/'), '#').'([^"]*)".*?</svg>\s*([\w ]+?)\s*<#s', $nav[0] ?? '', $links);

    return array_combine($links[2], $links[1]);
}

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
        ->toBe(['Home' => '/app', 'Profile' => '/app/profile', 'Membership' => '/app/membership', 'Alerts' => '/app/notifications', 'Search' => '/search']);
});
