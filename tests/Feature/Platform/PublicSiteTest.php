<?php

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;

it('renders the homepage server-side with the DB brand', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee(brand('name'))
        ->assertSee('<h1', false)
        ->assertSee('<title>', false);
});

it('reflects a brand change without any code change', function () {
    settings()->set([
        'brand.name' => 'Example Scholarly Commons',
        'brand.short_name' => 'ESC',
        'brand.primary_color' => '#0B5D3B',
    ]);

    $this->get('/')
        ->assertOk()
        ->assertSee('Example Scholarly Commons')
        ->assertSee('--color-brand:#0B5D3B', false)
        ->assertDontSee(config('platform.settings')['brand.name']['default']);
});

it('keeps the site out of search engines until indexing is enabled in production', function () {
    $this->get('/')->assertSee('<meta name="robots" content="noindex,nofollow">', false);

    settings()->set(['seo.allow_indexing' => true]);
    $this->get('/')->assertSee('<meta name="robots" content="noindex,nofollow">', false); // still not production
});

it('does not leak private settings into public HTML', function () {
    $this->get('/')
        ->assertDontSee((string) settings('contact.integration_contact_email'))
        ->assertDontSee((string) settings('email.from_address'));
});

it('does not load the Vue bundle on public pages', function () {
    $html = $this->get('/')->getContent();

    expect($html)->not->toContain('resources/js/app.js')
        ->and($html)->not->toContain('data-page=');
});

it('serves the Inertia member shell with public brand props only', function () {
    $this->get('/app/ui-kit')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Dev/UiKit')
            ->where('platform.settings.brand.name', brand('name'))
            ->missing('platform.settings.membership')
            ->missing('platform.settings.email')
            ->missing('platform.settings.contact.integration_contact_email')
            ->missing('platform.settings.seo'));
});

it('sends mail from the DB-configured sender', function () {
    settings()->set(['email.from_name' => 'Example Sender', 'email.from_address' => 'hello@example.org']);

    Mail::raw('Test body', fn ($message) => $message->to('member@example.org')->subject('Hi'));

    $sent = app('mailer')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
    $from = $sent->getFrom()[0];

    expect($from->getAddress())->toBe('hello@example.org')
        ->and($from->getName())->toBe('Example Sender');
});

it('links only to pages that exist', function () {
    foreach (['/', '/about', '/membership', '/verify', '/login'] as $page) {
        preg_match_all('#(?:href|action)="'.preg_quote(url('/'), '#').'(/[^"\\#?]*)?["\\#?]#', $this->get($page)->assertOk()->getContent(), $found);
        $paths = array_filter(array_unique($found[1]), fn ($path) => $path !== '' && ! preg_match('#^/(build|storage)/|^/logout$#', $path));

        expect($paths)->not->toBeEmpty()
            ->and(array_values(array_filter($paths, fn ($path) => ! page_exists($path))))->toBe([]);
    }
});

it('shows a menu link as soon as its page is built', function () {
    $this->get('/')->assertDontSee('/researchers', false)->assertDontSee('role="search"', false);

    Route::get('/researchers', fn () => 'ok');
    Route::get('/search', fn () => 'ok');

    $this->get('/')->assertSee('/researchers', false)->assertSee('role="search"', false)->assertDontSee('/educators', false);
});
