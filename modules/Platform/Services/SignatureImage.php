<?php

namespace Modules\Platform\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * The scanned signature on certificates. Unlike brand images it is kept in
 * private storage and never has a web address. The paper around the ink is made
 * transparent, so that it does not show as a white box on the certificate.
 */
class SignatureImage
{
    private const PATH = 'signature/certificate.png';

    /** Longest side in pixels: sharp in print, small in the PDF. */
    private const EDGE = 900;

    public function exists(): bool
    {
        return Storage::disk('local')->exists(self::PATH);
    }

    public function dataUri(): ?string
    {
        return $this->exists() ? 'data:image/png;base64,'.base64_encode((string) Storage::disk('local')->get(self::PATH)) : null;
    }

    public function remove(): void
    {
        Storage::disk('local')->delete(self::PATH);
    }

    public function save(UploadedFile $file): void
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($source === false) {
            throw ValidationException::withMessages(['file' => 'The image could not be read.']);
        }

        $scale = min(1, self::EDGE / max(imagesx($source), imagesy($source)));
        [$width, $height] = [max(1, (int) round(imagesx($source) * $scale)), max(1, (int) round(imagesy($source) * $scale))];
        $image = self::blank($width, $height);
        imagecopyresampled($image, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        $ink = $this->clearPaper($image, $width, $height);
        if ($ink === null) {
            throw ValidationException::withMessages(['file' => 'No signature was found. Use dark ink on plain white paper.']);
        }

        [$left, $top, $right, $bottom] = $ink;
        $cropped = self::blank($right - $left + 1, $bottom - $top + 1);
        imagecopy($cropped, $image, 0, 0, $left, $top, $right - $left + 1, $bottom - $top + 1);
        ob_start();
        imagepng($cropped, null, 9);
        Storage::disk('local')->put(self::PATH, (string) ob_get_clean());
    }

    /**
     * Turns paper into transparency, and returns the edges of the ink.
     * "Paper" is measured in the image itself, so a grey photo works too.
     *
     * @return array{int, int, int, int}|null
     */
    private function clearPaper(GdImage $image, int $width, int $height): ?array
    {
        $light = [];
        $seeThrough = 0;
        for ($y = 0; $y < $height; $y += 3) {
            for ($x = 0; $x < $width; $x += 3) {
                $pixel = (int) imagecolorat($image, $x, $y);
                (($pixel >> 24) & 0x7F) > 100 ? $seeThrough++ : $light[] = self::lightness($pixel);
            }
        }
        if ($light === []) {
            return null;
        }
        // Already cut out: only find its edges.
        $isCutOut = $seeThrough > (count($light) + $seeThrough) / 5;
        sort($light);
        $paper = $light[intdiv(count($light), 2)];
        [$clear, $solid] = [$paper * 0.82, $paper * 0.5];
        if (! $isCutOut && $paper < 90) {
            return null; // light ink on dark paper, or a black picture
        }

        $edges = null;
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $pixel = (int) imagecolorat($image, $x, $y);
                $alpha = ($pixel >> 24) & 0x7F;
                if (! $isCutOut) {
                    $alpha = max($alpha, (int) round(127 * min(1, max(0, (self::lightness($pixel) - $solid) / ($clear - $solid)))));
                    imagesetpixel($image, $x, $y, ($alpha << 24) | ($pixel & 0xFFFFFF));
                }
                if ($alpha < 64) {
                    $edges = $edges === null ? [$x, $y, $x, $y] : [min($edges[0], $x), min($edges[1], $y), max($edges[2], $x), max($edges[3], $y)];
                }
            }
        }

        return $edges;
    }

    private static function lightness(int $pixel): float
    {
        return 0.299 * (($pixel >> 16) & 0xFF) + 0.587 * (($pixel >> 8) & 0xFF) + 0.114 * ($pixel & 0xFF);
    }

    private static function blank(int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, 0x7FFFFFFF);

        return $image;
    }
}
