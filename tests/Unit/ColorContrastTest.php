<?php

use Modules\Platform\Enums\SettingType;
use Modules\Platform\Services\ColorContrast;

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
