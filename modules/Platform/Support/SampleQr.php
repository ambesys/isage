<?php

namespace Modules\Platform\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/**
 * The QR code on the sample certificate, as one compact SVG path (one unit
 * per module). It opens the verification form, never a real record.
 */
class SampleQr
{
    /** @return array{path: string, size: int} */
    public static function make(string $url): array
    {
        $matrix = Encoder::encode($url, ErrorCorrectionLevel::L())->getMatrix();
        $size = $matrix->getWidth();
        $path = '';

        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $run = 0;
                while ($x + $run < $size && $matrix->get($x + $run, $y) === 1) {
                    $run++;
                }
                if ($run > 0) {
                    $path .= "M{$x} {$y}h{$run}v1h-{$run}z";
                    $x += $run;
                }
            }
        }

        return ['path' => $path, 'size' => $size];
    }
}
