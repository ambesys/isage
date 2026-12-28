<?php

namespace Modules\Publications\Tools;

/** The h-index of numbers somebody typed. Only an answer to the visitor: never stored, shown on a profile or used to sort people (PRD). */
final class HIndex
{
    public const MAX_WORKS = 5000;

    /** @return array<int, int>|string the numbers, or what is wrong with the text */
    public static function read(string $text): array|string
    {
        if (preg_match('/^[\d\s,;]*$/u', $text) !== 1) {
            return 'Use whole numbers only, separated by spaces, commas or new lines.';
        }
        $numbers = preg_split('/[\s,;]+/u', $text, flags: PREG_SPLIT_NO_EMPTY) ?: [];

        return match (true) {
            $numbers === [] => 'Enter the number of citations of at least one publication.',
            count($numbers) > self::MAX_WORKS => 'This is more than '.number_format(self::MAX_WORKS).' publications.',
            max(array_map(strlen(...), $numbers)) > 7 => 'One of the numbers is too large. Separate the numbers with spaces, commas or new lines.',
            default => array_map(intval(...), $numbers),
        };
    }

    /**
     * @param  array<int, int>  $citations
     * @return array{h: int, i10: int, works: int, citations: int}
     */
    public static function of(array $citations): array
    {
        rsort($citations);
        $h = 0;
        while (isset($citations[$h]) && $citations[$h] > $h) {
            $h++;
        }

        return ['h' => $h, 'i10' => count(array_filter($citations, fn (int $n) => $n >= 10)), 'works' => count($citations), 'citations' => array_sum($citations)];
    }
}
