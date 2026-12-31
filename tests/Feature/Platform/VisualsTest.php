<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\Platform\Support\SampleQr;
use Modules\Shared\Support\PublicId;

it('shows a sample certificate whose IDs can never be real', function () {
    $svg = str($this->get('/')->assertOk()->getContent())->betweenFirst('viewBox="0 0 480 340"', '</svg>')->toString();
    preg_match_all('/SAMP?-?[A-Z0-9-]+-0+/', $svg, $ids);

    expect($svg)->toContain('>SAMPLE<', brand('name'))->and($ids[0])->toHaveCount(2);
    foreach ($ids[0] as $id) {
        expect(PublicId::kindOf(PublicId::normalise($id)))->toBeNull();
    }
});

it('draws the sample QR code as a square with its three corner markers', function () {
    $qr = SampleQr::make('https://example.org/verify');

    expect($qr['size'])->toBeGreaterThanOrEqual(21)
        ->and($qr['path'])->toStartWith('M0 0h7v1h-7z')
        ->toContain('M'.($qr['size'] - 7).' 0h7v1h-7z', 'M0 '.($qr['size'] - 7).'h7v1h-7z');
});

it('shows branded error pages', function (int $status, string $text) {
    Route::get('/_error', fn () => abort($status, headers: $status === 429 ? ['Retry-After' => 30] : []))->middleware('web');

    $this->get('/_error')->assertStatus($status)->assertSee($text)->assertSee(brand('name'))->assertSee('noindex,nofollow');
})->with([[403, 'You cannot open this page'], [404, 'Page not found'], [419, 'This page expired'], [429, 'Please try again in 30 seconds.']]);

it('keeps the reason on a 403 page', function () {
    Route::get('/_error', fn () => abort(403, 'Your account is restricted.'))->middleware('web');

    $this->get('/_error')->assertForbidden()->assertSee('Your account is restricted.');
});

it('renders the 500 and 503 pages without the database, settings or built assets', function (int $status, string $text) {
    config(['app.debug' => false]);
    DB::enableQueryLog();
    $html = view('errors.'.$status)->render();

    expect($html)->toContain($text)->not->toContain('/build/')->and(DB::getQueryLog())->toBe([]);

    Route::get('/_error', fn () => $status === 500 ? throw new RuntimeException('secret detail') : abort($status));
    $this->get('/_error')->assertStatus($status)->assertSee($text)->assertDontSee('secret detail');
})->with([[500, 'Something went wrong'], [503, 'Back soon']]);

it('credits third-party work with its licence', function () {
    $this->get('/credits')->assertOk()->assertSee('Tabler Icons')->assertSee('Permission is hereby granted');
});

it('shows the wide picture and the icon tiles on the About page', function () {
    $html = $this->get('/about')->assertOk()->getContent();

    expect($html)->toContain('viewBox="0 0 960 380"')->not->toContain('/images/about')
        ->and(substr_count(str($html)->betweenFirst('<ul class="not-list', '</ul>')->toString(), '<svg'))->toBe(4);
});

it('shows a teacher on the page for educators', function () {
    $picture = fn (string $path) => str($this->get($path)->assertOk()->getContent())->betweenFirst('viewBox="0 0 480 300"', '</svg>')->toString();

    expect($picture('/educators'))->not->toBe('')->not->toBe($picture('/researchers'));
});

it('labels the parts of the sample certificate on the membership page', function () {
    $this->get('/membership')->assertOk()->assertSee('Identifies this one certificate.')->assertSee('>4</text>', false);
});

it('shows the current brand on the 500 and 503 pages without the database', function (int $status) {
    settings()->set(['brand.name' => 'Example <Society>']);
    settings()->all();

    DB::enableQueryLog();
    expect(view('errors.'.$status)->render())->toContain('Example &lt;Society&gt;')->not->toContain('Example <Society>')
        ->and(DB::getQueryLog())->toBe([]);

    // Saving a new name replaces the old one.
    settings()->set(['brand.name' => 'Renamed']);
    settings()->all();
    expect(view('errors.'.$status)->render())->toContain('Renamed')->not->toContain('Society');
})->with([500, 503]);

it('still renders the 500 page when the brand file is missing or cannot be written', function () {
    config(['platform.offline_brand_file' => '/nonexistent/folder/brand-name.txt']);
    settings()->set(['brand.name' => 'Renamed']);

    expect(settings('brand.name'))->toBe('Renamed')
        ->and(view('errors.500')->render())->toContain('Something went wrong')->not->toContain('class="brand"');
});

it('names the data sources with their licences and links them from the footer', function () {
    $this->get('/credits')->assertOk()
        ->assertSee(['https://ror.org', 'Crossref', 'OpenAlex', 'GLEIF', 'https://creativecommons.org/publicdomain/zero/1.0/'], false);
    $this->get('/')->assertSee('Data sources &amp; credits', false);
});

it('shows a picture on the main public pages, hidden from screen readers and with unique ids', function (string $path) {
    $html = $this->get($path)->assertOk()->getContent();
    preg_match_all('/<svg[^>]*viewBox="0 0 480 300"[^>]*>(.*?)<\/svg>/s', $html, $pictures);
    preg_match_all('/<clipPath id="([^"]+)"/', $html, $ids);

    expect($pictures[0])->not->toBeEmpty()->and($ids[1])->toBe(array_unique($ids[1]));
    foreach ($pictures[0] as $i => $picture) {
        expect($picture)->toContain('aria-hidden="true"')->and(trim($pictures[1][$i]))->not->toBe('');
    }
})->with(['/', '/join', '/join/organization', '/login', '/register', '/contact', '/membership', '/get-involved', '/independent-scholars', '/organizations', '/journals', '/search', '/tools']);
