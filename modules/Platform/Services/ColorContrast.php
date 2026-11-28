<?php

namespace Modules\Platform\Services;

/**
 * WCAG 2.x relative-luminance contrast ratio.
 */
final class ColorContrast
{
    public static function isHex(string $hex): bool
    {
        return (bool) preg_match('/^#[0-9A-Fa-f]{6}$/', $hex);
    }

    public static function ratio(string $hexA, string $hexB): float
    {
        $la = self::luminance($hexA);
        $lb = self::luminance($hexB);

        [$light, $dark] = $la >= $lb ? [$la, $lb] : [$lb, $la];

        return ($light + 0.05) / ($dark + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        $channels = array_map(
            fn (string $pair) => hexdec($pair) / 255,
            str_split($hex, 2),
        );

        [$r, $g, $b] = array_map(
            fn (float $c) => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4,
            $channels,
        );

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}
