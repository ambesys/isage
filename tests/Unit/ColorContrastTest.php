<?php

use Modules\Platform\Enums\SettingType;
use Modules\Platform\Services\ColorContrast;

it('uses the same brand colours in the styles and the settings', function () {
    $css = strtoupper(file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css'));
    foreach (['brand' => 'primary', 'secondary' => 'secondary', 'accent' => 'accent'] as $token => $setting) {
        expect($css)->toContain(strtoupper("--color-{$token}: ").config('platform.settings')["brand.{$setting}_color"]['default'].';');
    }
});

it('computes WCAG contrast ratios', function () {
    expect(ColorContrast::ratio('#000000', '#FFFFFF'))->toEqualWithDelta(21.0, 0.01)
        ->and(ColorContrast::ratio('#FFFFFF', '#FFFFFF'))->toEqualWithDelta(1.0, 0.01);
});

it('keeps every default colour accessible on white', function () {
    foreach (config('platform.settings') as $key => $definition) {
        if (isset($definition['min_contrast_on_white'])) {
            expect(ColorContrast::ratio($definition['default'], '#FFFFFF'))
                ->toBeGreaterThanOrEqual($definition['min_contrast_on_white'], $key);
        }
    }
});

it('keeps text readable on both section tints', function () {
    preg_match_all('/--color-([a-z-]+): (#[0-9a-f]{6});/', file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css'), $m);
    $tokens = array_combine($m[1], $m[2]);

    foreach (['paper', 'paper-alt'] as $tint) {
        foreach (['ink', 'ink-muted', 'ink-subtle', 'brand', 'secondary', 'ok', 'warn', 'bad', 'info'] as $text) {
            expect(ColorContrast::ratio($tokens[$text], $tokens[$tint]))->toBeGreaterThanOrEqual(4.5, "$text on $tint");
        }
    }
    foreach ([['ok', 'sage-tint'], ['secondary', 'sage-tint'], ['brand', 'sage-soft'], ['brand', 'accent']] as [$text, $tint]) {
        expect(ColorContrast::ratio($tokens[$text], $tokens[$tint]))->toBeGreaterThanOrEqual(4.5, "$text on $tint");
    }
});

it('validates hex colours', function () {
    expect(ColorContrast::isHex('#1F4E79'))->toBeTrue()
        ->and(ColorContrast::isHex('1F4E79'))->toBeFalse()
        ->and(ColorContrast::isHex('#fff'))->toBeFalse()
        ->and(ColorContrast::isHex('red;}body{'))->toBeFalse();
});

it('casts and serialises setting types', function () {
    expect(SettingType::Bool->cast('1'))->toBeTrue()
        ->and(SettingType::Bool->cast('0'))->toBeFalse()
        ->and(SettingType::Int->cast('16'))->toBe(16)
        ->and(SettingType::Bool->serialize(true))->toBe('1')
        ->and(SettingType::Color->serialize('#1f4e79'))->toBe('#1F4E79')
        ->and(SettingType::String->serialize('  name  '))->toBe('name');
});
