<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\Platform\Support\SampleQr;
use Modules\Shared\Support\PublicId;

it('shows a sample certificate whose IDs can never be real', function () {
    $svg = str($this->get('/')->assertOk()->getContent())->between('<svg  class="mx-auto', '</svg>')->toString();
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

it('serves every image the About page asks for, and credits the photographer', function () {
    preg_match_all('#/images/[a-z0-9.-]+#', $this->get('/about')->assertOk()->getContent(), $found);
    $files = array_unique($found[0]);

    expect($files)->toHaveCount(4);
    foreach ($files as $file) {
        expect(public_path($file))->toBeFile();
    }
    $this->get('/credits')->assertSee('Ahmet Polat');
});

it('labels the parts of the sample certificate on the membership page', function () {
    $this->get('/membership')->assertOk()->assertSee('Identifies this one certificate.')->assertSee('>4</text>', false);
});
