<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Platform\Models\BrandAsset;
use Modules\Platform\Services\BrandImages;
use Modules\Platform\Services\SvgCleaner;

function svgFile(string $body = '<path d="M0 0H10V10Z" fill="#123456"/>'): UploadedFile
{
    return UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10">'.$body.'</svg>');
}

it('shows the built-in symbol with the name as text, and the icons', function () {
    $this->get('/')->assertOk()
        ->assertSee('src="'.asset('brand/symbol-white.svg').'" alt=""', false)
        ->assertSee('>'.e(brand('name')).'</span>', false)
        ->assertSee('<link rel="icon" href="'.asset('brand/favicon.svg').'">', false)
        ->assertSee('<link rel="apple-touch-icon" href="'.asset('brand/mark.png').'">', false)
        ->assertSee('<meta property="og:image" content="'.asset('brand/share.png').'">', false);
});

it('ships every built-in file, and each SVG passes the upload rules', function () {
    foreach (config('platform.brand_files') as $file) {
        expect(public_path($file))->toBeFile();
        if (str_ends_with($file, '.svg')) {
            expect(app(SvgCleaner::class)->clean(file_get_contents(public_path($file))))->toContain('<path');
        }
    }
    expect(filesize(public_path('favicon.ico')))->toBeGreaterThan(0);
});

it('saves a logo with its versions and never mixes two logos', function () {
    Storage::fake('public');
    $admin = staff('super_admin');

    $this->actingAs($admin)->post('/admin/settings/assets', ['kind' => 'logo_light', 'file' => svgFile(), 'versions' => ['logo_dark' => fakePng(), 'mark' => fakePng()]])->assertSessionHasNoErrors();
    expect(BrandAsset::query()->pluck('mime', 'kind')->all())->toEqual(['logo_light' => 'image/svg+xml', 'logo_dark' => 'image/png', 'mark' => 'image/png'])
        ->and(settings()->assetUrl('favicon'))->toBeNull()
        ->and(settings()->assetUrl('og_default'))->toBe(asset('brand/share.png'));

    // The next logo comes without a white version: the old one must not stay.
    $this->post('/admin/settings/assets', ['kind' => 'logo_light', 'file' => fakePng()])->assertSessionHasNoErrors();
    expect(BrandAsset::query()->pluck('kind')->all())->toBe(['logo_light']);

    $this->delete('/admin/settings/assets/logo_light')->assertSessionHasNoErrors();
    expect(settings()->assetUrl('logo_dark'))->toBe(asset('brand/symbol-white.svg'));
});

it('keeps brand images behind the brand permission', function () {
    $this->actingAs(staff('platform_admin'))->post('/admin/settings/assets', ['kind' => 'logo_light', 'file' => svgFile()])->assertForbidden();
    $this->delete('/admin/settings/assets/logo_light')->assertForbidden();
});

it('refuses an SVG where a picture is needed, and unknown versions', function () {
    $this->actingAs(staff('super_admin'))->post('/admin/settings/assets', ['kind' => 'og_default', 'file' => svgFile()])->assertSessionHasErrors('file');
    $this->post('/admin/settings/assets', ['kind' => 'logo_light', 'file' => svgFile(), 'versions' => ['og_default' => fakePng()]])->assertSessionHasErrors('versions');
    $this->post('/admin/settings/assets', ['kind' => 'logo_light', 'file' => svgFile(), 'versions' => ['mark' => svgFile()]])->assertSessionHasErrors('versions.mark');
    expect(BrandAsset::query()->count())->toBe(0);
});

it('removes anything active from an SVG', function () {
    $clean = app(SvgCleaner::class)->clean('<?xml version="1.0"?><!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd"><svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xmlns:x="urn:x" width="20" height="10" onload="alert(1)"><title>t</title><x:thing/><!-- c --><linearGradient id="g"><stop offset="0" stop-color="red"/></linearGradient><g onclick="alert(1)" xlink:href="javascript:alert(1)" style="fill:url(#g);background:url(https://evil.test/a)"><path d="M0 0H1" fill="url(https://evil.test/b)" stroke="#fff"/></g></svg>');

    expect($clean)->toContain('viewBox="0 0 20 10"', 'fill="url(#g)"', 'stroke="#fff"')
        ->not->toContain('alert', 'evil', 'onload', 'onclick', 'href', 'DOCTYPE', '<!--', 'thing', 'style');
});

it('refuses SVG content it cannot keep', function (string $svg, string $message) {
    expect(fn () => app(SvgCleaner::class)->clean($svg))->toThrow(ValidationException::class, $message);
})->with(function () {
    $wrap = fn (string $body) => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1">'.$body.'</svg>';

    return [
        'script' => [$wrap('<script>alert(1)</script>'), '<script>'],
        'foreign content' => [$wrap('<g><foreignObject/></g>'), '<foreignObject>'],
        'reference' => [$wrap('<use href="#a"/>'), '<use>'],
        'picture' => [$wrap('<image href="data:image/png;base64,AA"/>'), 'only wraps a picture'],
        'text' => [$wrap('<text>A</text>'), 'outlines'],
        'style sheet' => [$wrap('<style>@import "https://evil.test"</style>'), 'style sheet'],
        'entity' => ['<!DOCTYPE svg [<!ENTITY a "b">]>'.$wrap(''), 'entity'],
        'not svg' => ['<html/>', 'not a valid SVG'],
        'no size' => ['<svg xmlns="http://www.w3.org/2000/svg"/>', 'no size'],
        'too large' => [$wrap(str_repeat(' ', 600 * 1024)), 'too large'],
    ];
});

it('gives certificates the uploaded seal, or the built-in one', function () {
    Storage::fake('public');
    $images = app(BrandImages::class);
    expect(base64_decode(explode(',', $images->dataUri('certificate_seal'))[1]))->toBe(file_get_contents(public_path('brand/seal.svg')));

    $this->actingAs(staff('super_admin'))->post('/admin/settings/assets', ['kind' => 'certificate_seal', 'file' => svgFile()])->assertSessionHasNoErrors();
    expect(base64_decode(explode(',', $images->dataUri('certificate_seal'))[1]))->toContain('#123456');
});
