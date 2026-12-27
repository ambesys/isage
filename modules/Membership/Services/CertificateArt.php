<?php

namespace Modules\Membership\Services;

/**
 * The frame of a certificate, drawn in the brand colours: a band with fine
 * interlaced lines, as on banknotes, between two gold lines, and a pale rosette
 * behind the text. Lines instead of pictures stay sharp at any size, and the
 * gradients are built from short pieces because the PDF engine has none. It also
 * ignores the viewBox, so width and height must use the same units as the drawing.
 */
class CertificateArt
{
    private const W = 297.0;

    private const H = 210.0;

    /** Outer and inner edge of the band, in millimetres from the edge of the paper. */
    private const OUTER = 7.0;

    private const INNER = 16.0;

    public function page(string $primary, string $accent): string
    {
        [$w, $h, $o, $i] = [self::W, self::H, self::OUTER, self::INNER];
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'">';

        $svg .= $this->rosette($w / 2, 100, 62, 24, 12, $primary, 0.12, 0.07);

        $svg .= '<path fill="'.$primary.'" fill-rule="evenodd" d="'.$this->box($o).$this->box($i).'"/>';
        $svg .= $this->band($this->mix($accent, '#ffffff', 0.35));
        foreach ([[$o, $o], [$w - $o, $o], [$o, $h - $o], [$w - $o, $h - $o]] as [$x, $y]) {
            $size = $i - $o;
            [$x, $y] = [$x === $o ? $x : $x - $size, $y === $o ? $y : $y - $size];
            $svg .= '<rect x="'.$x.'" y="'.$y.'" width="'.$size.'" height="'.$size.'" fill="'.$primary.'"/>';
            $svg .= $this->rosette($x + $size / 2, $y + $size / 2, $size / 2 - 0.9, 10, 8, $this->mix($accent, '#ffffff', 0.45), 0.14, 1);
        }

        return $svg.$this->goldBox($o, 0.9, $accent).$this->goldBox($i, 0.7, $accent).$this->notchedBox($i + 3, 4, $accent).'</svg>';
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

    /** Interlaced waves along the four sides, between the corners. */
    private function band(string $colour): string
    {
        [$w, $h, $o, $i] = [self::W, self::H, self::OUTER, self::INNER];
        $middle = ($o + $i) / 2;
        $svg = '';
        foreach ([true, false] as $horizontal) {
            [$from, $to] = [$i, ($horizontal ? $w : $h) - $i];
            // A whole number of waves, so both ends meet the corners alike.
            $waves = (int) round(($to - $from) / 13);
            foreach ([$middle, ($horizontal ? $h : $w) - $middle] as $centre) {
                for ($line = 0; $line < 8; $line++) {
                    $d = '';
                    $steps = $waves * 16;
                    for ($s = 0; $s <= $steps; $s++) {
                        $t = $s / $steps * $waves * 2 * M_PI;
                        $along = round($from + ($to - $from) * $s / $steps, 2);
                        $across = round($centre + 3.5 * sin($t + $line * M_PI / 4) * (0.72 + 0.28 * cos(2 * $t)), 2);
                        $d .= ($s === 0 ? 'M' : 'L').($horizontal ? "{$along} {$across}" : "{$across} {$along}");
                    }
                    $svg .= '<path d="'.$d.'" fill="none" stroke="'.$colour.'" stroke-width="0.13" stroke-opacity="0.75"/>';
                }
            }
        }

        return $svg;
    }

    /** Turned ovals that form a rosette. */
    private function rosette(float $x, float $y, float $radius, int $ovals, int $petals, string $colour, float $stroke, float $opacity): string
    {
        $svg = '';
        for ($n = 0; $n < $ovals; $n++) {
            $d = '';
            for ($s = 0; $s <= 180; $s++) {
                $a = $s / 180 * 2 * M_PI;
                $r = $radius * (0.68 + 0.32 * sin($petals / 2 * $a + $n / $ovals * 2 * M_PI)) * ($radius < 10 ? 1 : 0.86 + 0.14 * cos($petals * $a));
                $d .= ($s === 0 ? 'M' : 'L').round($x + $r * cos($a), 2).' '.round($y + $r * sin($a), 2);
            }
            $svg .= '<path d="'.$d.'Z" fill="none" stroke="'.$colour.'" stroke-width="'.$stroke.'" stroke-opacity="'.$opacity.'"/>';
        }

        return $svg;
    }

    /** A frame whose colour moves between dark and light gold, like metal in the light. */
    private function goldBox(float $inset, float $width, string $accent): string
    {
        $svg = '';
        foreach ([[self::W, true], [self::H, false]] as [$length, $horizontal]) {
            $pieces = 90;
            $size = ($length - 2 * $inset) / $pieces;
            for ($p = 0; $p < $pieces; $p++) {
                $shine = 0.5 + 0.5 * cos($p / $pieces * 6 * M_PI);
                $colour = $shine > 0.5 ? $this->mix($accent, '#fff3cf', ($shine - 0.5) * 1.3) : $this->mix($accent, '#5a4214', (0.5 - $shine) * 0.8);
                $at = round($inset + $p * $size, 3);
                $long = round($size + ($p === $pieces - 1 ? 0 : 0.15), 3); // a little overlap hides the joints
                foreach ([$inset - $width / 2, ($horizontal ? self::H : self::W) - $inset - $width / 2] as $side) {
                    $svg .= $horizontal
                        ? "<rect x=\"{$at}\" y=\"{$side}\" width=\"{$long}\" height=\"{$width}\" fill=\"{$colour}\"/>"
                        : "<rect x=\"{$side}\" y=\"{$at}\" width=\"{$width}\" height=\"{$long}\" fill=\"{$colour}\"/>";
                }
            }
        }

        return $svg;
    }

    /** A thin line with corners cut inwards. */
    private function notchedBox(float $inset, float $cut, string $accent): string
    {
        [$l, $t, $r, $b] = [$inset, $inset, self::W - $inset, self::H - $inset];
        $k = $cut * 0.5523; // a quarter circle as a Bézier curve
        $d = 'M'.($l + $cut)." {$t}L".($r - $cut)." {$t}C".($r - $cut).' '.($t + $k).' '.($r - $k).' '.($t + $cut)." {$r} ".($t + $cut)
            ."L{$r} ".($b - $cut).'C'.($r - $k).' '.($b - $cut).' '.($r - $cut).' '.($b - $k).' '.($r - $cut)." {$b}"
            .'L'.($l + $cut)." {$b}C".($l + $cut).' '.($b - $k).' '.($l + $k).' '.($b - $cut)." {$l} ".($b - $cut)
            ."L{$l} ".($t + $cut).'C'.($l + $k).' '.($t + $cut).' '.($l + $cut).' '.($t + $k).' '.($l + $cut)." {$t}Z";

        return '<path d="'.$d.'" fill="none" stroke="'.$accent.'" stroke-width="0.3"/>';
    }

    private function box(float $inset): string
    {
        return "M{$inset} {$inset}H".(self::W - $inset).'V'.(self::H - $inset)."H{$inset}Z";
    }

    private function mix(string $from, string $to, float $share): string
    {
        $parts = fn (string $hex) => array_map(hexdec(...), str_split(ltrim($hex, '#'), 2));
        [$a, $b] = [$parts($from), $parts($to)];

        return '#'.implode('', array_map(fn (int $k) => sprintf('%02x', (int) round($a[$k] + ($b[$k] - $a[$k]) * $share)), [0, 1, 2]));
    }
}
