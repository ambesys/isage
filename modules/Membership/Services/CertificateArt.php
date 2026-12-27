<?php

namespace Modules\Membership\Services;

/**
 * The background of a certificate, drawn in the brand colours: a
 * plain band with a thick gold line inside it, and a very pale rosette behind the
 * text. The margin outside the band stays white, so home printers cut nothing off. Shapes instead of pictures stay sharp at any size. The PDF engine has no gradients and ignores the viewBox,
 * so width and height must use the same units as the drawing.
 */
class CertificateArt
{
    public const PAPER = '#fcfaf4';

    /** White space around the frame, in mm. */
    public const MARGIN = 9.0;

    private const W = 297.0;

    private const H = 210.0;

    public function page(string $primary, string $accent): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="'.self::W.'" height="'.self::H.'" viewBox="0 0 '.self::W.' '.self::H.'">'
            .'<rect x="'.(self::MARGIN + 1).'" y="'.(self::MARGIN + 1).'" width="'.(self::W - 2 * self::MARGIN - 2).'" height="'.(self::H - 2 * self::MARGIN - 2).'" fill="'.self::PAPER.'"/>'
            .$this->rosette(self::W / 2, 100, 62, 24, 12, $primary, 0.1, 0.03)
            .$this->line(self::MARGIN + 2.5, 5, $primary).$this->line(self::MARGIN + 5.7, 1.5, $accent).'</svg>';
    }

    /** The accent colour, dark enough to read as text on the paper. */
    public function readable(string $accent): string
    {
        for ($share = 0.0; $share < 1; $share += 0.02) {
            $colour = $this->mix($accent, '#2a1d00', $share);
            if ((self::light(self::PAPER) + 0.05) / (self::light($colour) + 0.05) >= 4.6) {
                return $colour;
            }
        }

        return '#2a1d00';
    }

    /** A horizontal gold line that fades out at both ends, with a diamond in the middle. */
    public function rule(string $accent): string
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="110" height="4" viewBox="0 0 110 4">';
        for ($x = 0; $x < 48; $x++) {
            $opacity = round(min(1, ($x + 1) / 40), 3);
            $svg .= '<rect x="'.$x.'" y="1.8" width="1" height="0.4" fill="'.$accent.'" fill-opacity="'.$opacity.'"/>'
                .'<rect x="'.(109 - $x).'" y="1.8" width="1" height="0.4" fill="'.$accent.'" fill-opacity="'.$opacity.'"/>';
        }

        return $svg.'<path fill="'.$accent.'" d="M55 0.2L57.4 2L55 3.8L52.6 2Z"/><path fill="'.$accent.'" d="M50.4 1.2L51.4 2L50.4 2.8L49.4 2Z"/><path fill="'.$accent.'" d="M59.6 1.2L60.6 2L59.6 2.8L58.6 2Z"/></svg>';
    }

    /** Turned ovals that form a rosette. */
    private function rosette(float $x, float $y, float $radius, int $ovals, int $petals, string $colour, float $stroke, float $opacity): string
    {
        $svg = '';
        for ($n = 0; $n < $ovals; $n++) {
            $d = '';
            for ($s = 0; $s <= 180; $s++) {
                $a = $s / 180 * 2 * M_PI;
                $r = $radius * (0.68 + 0.32 * sin($petals / 2 * $a + $n / $ovals * 2 * M_PI)) * (0.86 + 0.14 * cos($petals * $a));
                $d .= ($s === 0 ? 'M' : 'L').round($x + $r * cos($a), 2).' '.round($y + $r * sin($a), 2);
            }
            $svg .= '<path d="'.$d.'Z" fill="none" stroke="'.$colour.'" stroke-width="'.$stroke.'" stroke-opacity="'.$opacity.'"/>';
        }

        return $svg;
    }

    private function line(float $inset, float $width, string $colour): string
    {
        return '<rect x="'.$inset.'" y="'.$inset.'" width="'.(self::W - 2 * $inset).'" height="'.(self::H - 2 * $inset).'" fill="none" stroke="'.$colour.'" stroke-width="'.$width.'"/>';
    }

    /** Relative luminance as in WCAG 2. */
    private static function light(string $hex): float
    {
        [$r, $g, $b] = array_map(function (string $part): float {
            $v = hexdec($part) / 255;

            return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    private function mix(string $from, string $to, float $share): string
    {
        $parts = fn (string $hex) => array_map(hexdec(...), str_split(ltrim($hex, '#'), 2));
        [$a, $b] = [$parts($from), $parts($to)];

        return '#'.implode('', array_map(fn (int $k) => sprintf('%02x', (int) round($a[$k] + ($b[$k] - $a[$k]) * $share)), [0, 1, 2]));
    }
}
