<?php

namespace Modules\Membership\Services;

use Dompdf\Dompdf;

/**
 * Finds the largest size at which a name fits on the certificate: about three
 * times the body text, smaller for long names, on one line if possible and never on
 * more than two. The lines are broken here, so the PDF engine cannot add one.
 */
class CertificateNameFit
{
    /** In points. The body text is 12.5. */
    public const LARGEST = 39.0;

    /** Two lines need more height, so they start smaller. */
    public const LARGEST_OF_TWO = 26.0;

    public const SMALLEST = 11.0;

    /** Below this size, two larger lines are easier to read than one. */
    private const ONE_LINE = 21.0;

    /** 225 mm in points. */
    private const WIDTH = 637.0;

    private const STEP = 0.5;

    /** @return array{size: float, lines: non-empty-list<string>} */
    public function fit(string $name, Dompdf $pdf): array
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        // Widths grow evenly with the size, so each letter is measured once.
        $widths = $this->widths($name, $pdf);

        for ($size = self::LARGEST; $size >= self::ONE_LINE; $size -= self::STEP) {
            if (array_sum($widths) * $size <= self::WIDTH) {
                return ['size' => $size, 'lines' => [$name]];
            }
        }
        for ($size = self::LARGEST_OF_TWO; $size >= self::SMALLEST; $size -= self::STEP) {
            $at = $this->breakAt($name, $widths, self::WIDTH / $size);
            if ($at !== null) {
                return ['size' => $size, 'lines' => [trim(mb_substr($name, 0, $at)), trim(mb_substr($name, $at))]];
            }
        }

        return ['size' => self::SMALLEST, 'lines' => $this->shorten($name, $widths, self::WIDTH / self::SMALLEST)];
    }

    /** @return list<float> width of each letter at a size of 1 */
    private function widths(string $name, Dompdf $pdf): array
    {
        $metrics = $pdf->getFontMetrics();
        $font = $metrics->getFont('certificate display');

        return array_map(
            // Letters our font does not have come from another font: count them as a full square.
            fn (string $letter) => CertificateName::printable($letter) ? $metrics->getTextWidth($letter, $font, 100) / 100 : 1.0,
            mb_str_split($name),
        );
    }

    /**
     * The most even break into two lines that both fit, at a space if there is one.
     *
     * @param  list<float>  $widths
     */
    private function breakAt(string $name, array $widths, float $limit): ?int
    {
        $letters = mb_str_split($name);
        $spaces = array_keys($letters, ' ', true);
        $total = array_sum($widths);
        $best = null;
        $bestWidth = $limit;
        foreach ([$spaces, array_keys($letters)] as $places) {
            foreach ($places as $at) {
                $first = array_sum(array_slice($widths, 0, $at));
                $widest = max($first, $total - $first);
                if ($at > 0 && $widest <= $bestWidth) {
                    [$best, $bestWidth] = [$at, $widest];
                }
            }
            // Never cut a word in two while there is a space that works, or that would work at a smaller size.
            if ($best !== null || ($spaces !== [] && $limit < self::WIDTH / self::SMALLEST - 0.01)) {
                return $best;
            }
        }

        return $best;
    }

    /**
     * Only for names that do not fit at all. The verification page shows them in full.
     *
     * @param  list<float>  $widths
     * @return non-empty-list<string>
     */
    private function shorten(string $name, array $widths, float $limit): array
    {
        $lines = [''];
        $used = 0.0;
        foreach (mb_str_split($name) as $i => $letter) {
            if ($used + $widths[$i] > $limit - (count($lines) === 2 ? 1.5 : 0)) {
                if (count($lines) === 2) {
                    return [trim($lines[0]), rtrim($lines[1]).'…'];
                }
                // Move an unfinished word to the second line, unless it is the whole line.
                $space = mb_strrpos($lines[0], ' ');
                $rest = $space ? mb_substr($lines[0], $space + 1) : '';
                $lines = [$space ? mb_substr($lines[0], 0, $space) : $lines[0], $rest];
                $used = $rest === '' ? 0.0 : array_sum(array_slice($widths, $i - mb_strlen($rest), mb_strlen($rest)));
            }
            $lines[count($lines) - 1] .= $letter;
            $used += $widths[$i];
        }

        return array_map(trim(...), $lines);
    }
}
