<?php

namespace Modules\Membership\Services;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use GdImage;

/** Draws the front of the membership card as a PNG, to keep on a phone. The same content and layout as the PDF. */
class CardPicture
{
    private const WIDTH = 85.6;

    private const HEIGHT = 54.0;

    /** Pixels per mm of the finished picture. It is drawn twice as large, for smooth edges. */
    private const SCALE = 20;

    private const DRAWN = self::SCALE * 2;

    private const GREY = '#4a4f5c';

    private GdImage $image;

    /** @param  array<string, mixed>  $card  from MembershipCard */
    public function draw(array $card, ?string $photo, ?string $mark): string
    {
        $this->image = imagecreatetruecolor((int) (self::WIDTH * self::DRAWN), (int) (self::HEIGHT * self::DRAWN));
        $primary = $card['primary'];

        $this->box(0, 0, self::WIDTH, self::HEIGHT, CertificateArt::PAPER);
        $this->box(0, 0, self::WIDTH, 10, $primary);
        $this->box(0, 10, self::WIDTH, 0.7, $card['accent']);
        $logo = $mark ? @imagecreatefromstring((string) base64_decode(substr($mark, (int) strpos($mark, ',') + 1))) : false;
        if ($logo !== false) {
            $this->place($logo, 3, 0, 10);
        }
        $this->text($card['brandName'], $logo !== false ? 13.5 : 5, 6.9, 16, '#ffffff', 'SourceSerif4Display-Bold');
        $this->text('Membership card', self::WIDTH - 5 - $this->width('Membership card', 8), 6.3, 8, '#ffffff');

        $face = $photo !== null ? @imagecreatefromstring($photo) : false;
        if ($face !== false) {
            $this->place($face, 5, 14, 19);
        } else {
            imagefilledellipse($this->image, $this->px(14.5), $this->px(23.5), $this->px(19), $this->px(19), $this->colour($primary));
            $this->text($card['initials'], 14.5 - $this->width($card['initials'], 20, 'SourceSerif4Display-Semibold') / 2, 26, 20, '#ffffff', 'SourceSerif4Display-Semibold');
        }

        $y = 13.0;
        foreach ($card['name']['lines'] as $line) {
            $y += $card['name']['size'] * 0.38;
            $this->text($line, 28, $y, $card['name']['size'], $primary, 'SourceSerif4Display-Semibold');
        }
        $this->text('Member · '.$card['category'], 28, $y += 5, 8.5, $primary);
        if ($card['affiliation']) {
            $y += 1.6;
            foreach ($card['affiliation']['lines'] as $line) {
                $this->text($line, 28, $y += 2.7, $card['affiliation']['size'], self::GREY);
            }
            $this->tick(28.8 + $this->width(end($card['affiliation']['lines']), $card['affiliation']['size']), $y, $primary);
        }

        if ($card['watermark']) {
            $this->watermark($card['watermark']);
        }

        foreach (array_filter([[5, $card['idLabel'], $card['memberId'], 10.5], $card['since'] ? [28, 'Member since', $card['since'], 7.5] : null, [45, 'Issued', $card['issued'], 7.5]]) as [$x, $label, $value, $size]) {
            $this->text($label, $x, 42.4, 6.5, self::GREY);
            $this->text($value, $x, 46.8, $size, $size > 8 ? $primary : '#1f2430', $size > 8 ? 'SourceSerif4Display-Semibold' : 'SourceSerif4-Regular');
        }
        $this->code($card['verifyUrl'], ...$card['qrBox']);
        $this->text(($face !== false ? 'Photo provided by the member. ' : '').$card['brandName'].' does not verify legal identity.', 5, 52, 6, self::GREY);

        $finished = imagecreatetruecolor((int) (self::WIDTH * self::SCALE), (int) (self::HEIGHT * self::SCALE));
        imagecopyresampled($finished, $this->image, 0, 0, 0, 0, imagesx($finished), imagesy($finished), imagesx($this->image), imagesy($this->image));
        ob_start();
        imagepng($finished);

        return (string) ob_get_clean();
    }

    private function px(float $millimetres): int
    {
        return (int) round($millimetres * self::DRAWN);
    }

    private function colour(string $hex, int $transparency = 0): int
    {
        [$r, $g, $b] = array_map(fn (string $part) => max(0, min(255, (int) hexdec($part))), str_split(ltrim($hex, '#'), 2));

        return (int) imagecolorallocatealpha($this->image, $r, $g, $b, max(0, min(127, $transparency)));
    }

    private function box(float $x, float $y, float $width, float $height, string $colour): void
    {
        imagefilledrectangle($this->image, $this->px($x), $this->px($y), $this->px($x + $width) - 1, $this->px($y + $height) - 1, $this->colour($colour));
    }

    private function place(GdImage $picture, float $x, float $y, float $edge): void
    {
        imagecopyresampled($this->image, $picture, $this->px($x), $this->px($y), 0, 0, $this->px($edge), $this->px($edge), imagesx($picture), imagesy($picture));
    }

    /** GD counts 96 points to the inch as pixels, so the size is converted to the scale of the drawing. */
    private function size(float $points): float
    {
        return $points * 25.4 / 72 * self::DRAWN * 0.75;
    }

    private static function font(string $name): string
    {
        return resource_path("fonts/certificate/{$name}.ttf");
    }

    private function width(string $text, float $points, string $font = 'SourceSerif4-Regular'): float
    {
        $box = (array) imagettfbbox($this->size($points), 0, self::font($font), $text);

        return ($box[2] - $box[0]) / self::DRAWN;
    }

    /** `$y` is the line the letters stand on. */
    private function text(string $text, float $x, float $y, float $points, string $colour, string $font = 'SourceSerif4-Regular'): void
    {
        imagettftext($this->image, $this->size($points), 0, $this->px($x), $this->px($y), $this->colour($colour), self::font($font), $text);
    }

    private function tick(float $x, float $y, string $colour): void
    {
        imagesetthickness($this->image, $this->px(0.32));
        imageline($this->image, $this->px($x), $this->px($y - 0.7), $this->px($x + 0.6), $this->px($y), $this->colour($colour));
        imageline($this->image, $this->px($x + 0.6), $this->px($y), $this->px($x + 1.7), $this->px($y - 1.7), $this->colour($colour));
        imagesetthickness($this->image, 1);
    }

    private function watermark(string $text): void
    {
        imagettftext($this->image, $this->size(20), 20, $this->px(12), $this->px(46), $this->colour('#b42318', 90), self::font('SourceSerif4Display-Bold'), $text);
    }

    /** The QR code on white, with an empty margin so that a camera finds it. */
    private function code(string $data, float $x, float $y, float $edge, float $margin): void
    {
        $this->box($x, $y, $edge, $edge, '#ffffff');
        $matrix = Encoder::encode($data, ErrorCorrectionLevel::L())->getMatrix();
        $dot = ($edge - 2 * $margin) / $matrix->getWidth();
        for ($row = 0; $row < $matrix->getHeight(); $row++) {
            for ($column = 0; $column < $matrix->getWidth(); $column++) {
                if ($matrix->get($column, $row) === 1) {
                    $this->box($x + $margin + $column * $dot, $y + $margin + $row * $dot, $dot, $dot, '#000000');
                }
            }
        }
    }
}
