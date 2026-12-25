<?php

use Illuminate\Support\Facades\Storage;

it('shows footer text and social links only when they are set', function () {
    $this->get('/')->assertOk()->assertDontSee('aria-label="Social media"', false);

    $this->actingAs(staff('super_admin'))->put('/admin/settings', ['values' => [
        'brand.footer_text' => 'Formal <b>Name</b>',
        'social.linkedin' => 'https://www.linkedin.com/company/example',
        'social.x' => '',
    ]])->assertSessionHasNoErrors();
    auth()->logout();

    $this->get('/')->assertSee('Formal &lt;b&gt;Name&lt;/b&gt;', false)
        ->assertSee('href="https://www.linkedin.com/company/example"', false)
        ->assertDontSee('>X</a>', false);
});

it('lets footer text and social links be cleared again', function () {
    settings()->set(['brand.footer_text' => 'Old', 'social.youtube' => 'https://youtube.com/@example']);

    $this->actingAs(staff('super_admin'))->put('/admin/settings', ['values' => ['brand.footer_text' => '', 'social.youtube' => '']])
        ->assertSessionHasNoErrors();

    expect(brand('footer_text'))->toBe('')->and(settings('social.youtube'))->toBe('');
});

it('rejects unsafe social links and over-long footer text', function (string $key, string $value) {
    $this->actingAs(staff('super_admin'))->put('/admin/settings', ['values' => [$key => $value]])->assertSessionHasErrors($key);
})->with([
    'script url' => ['social.x', 'javascript:alert(1)'],
    'plain http' => ['social.x', 'http://x.com/example'],
    'long footer' => ['brand.footer_text', str_repeat('a', 501)],
]);

it('keeps social links behind the brand permission', function () {
    $this->actingAs(staff('platform_admin'))->put('/admin/settings', ['values' => ['social.x' => 'https://x.com/example']])->assertForbidden();
});

it('uses the uploaded favicon and social sharing image on public pages', function (string $kind, string $markup) {
    Storage::fake('public');
    $this->actingAs(staff('super_admin'))->post('/admin/settings/assets', ['kind' => $kind, 'file' => fakePng()])->assertSessionHasNoErrors();

    $this->get('/')->assertSee($markup.settings()->assetUrl($kind).'"', false);
})->with([
    ['favicon', '<link rel="icon" href="'],
    ['og_default', '<meta property="og:image" content="'],
]);
