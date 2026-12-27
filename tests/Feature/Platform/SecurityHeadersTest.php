<?php

use Illuminate\Support\Facades\Route;

it('sends the security headers on public, member and error pages', function (string $path, int $status) {
    $this->actingAs(member());
    $policy = $this->get($path)->assertStatus($status)
        ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')->headers->get('Content-Security-Policy');

    expect($policy)->toContain("script-src 'self';", "frame-ancestors 'none'", "object-src 'none'")
        ->not->toContain('unsafe-eval')->not->toContain("script-src 'self' 'unsafe-inline'");
})->with([['/', 200], ['/app', 200], ['/no-such-page', 404]]);

it('allows the bot check only when it is set up, and asks for HTTPS only over HTTPS', function () {
    $this->get('/contact')->assertHeaderMissing('Strict-Transport-Security');
    config(['services.turnstile.site_key' => 'key']);
    $response = $this->get('https://localhost/contact')->assertHeader('Strict-Transport-Security', 'max-age=2592000');
    expect($response->headers->get('Content-Security-Policy'))->toContain("script-src 'self' https://challenges.cloudflare.com;");
});

it('lets our own pages frame a document and keeps a stricter header', function () {
    Route::get('/_doc', fn () => response('%PDF', 200, ['Content-Type' => 'application/pdf', 'Referrer-Policy' => 'no-referrer']));
    $this->get('/_doc')->assertHeader('Content-Security-Policy', "frame-ancestors 'self'")
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('Referrer-Policy', 'no-referrer');
});

it('has no inline scripts in any page template, because the browser would refuse them', function () {
    $found = [];
    foreach ([resource_path('views'), base_path('modules')] as $root) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with($file->getFilename(), '.blade.php')
                && preg_match('/<script(?![^>]*(\bsrc=|application\/ld\+json))|\son(click|change|submit|load|input|error)=|javascript:/i', (string) file_get_contents($file->getPathname()))) {
                $found[] = $file->getPathname();
            }
        }
    }
    expect($found)->toBe([]);
});
