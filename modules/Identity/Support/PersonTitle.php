<?php

namespace Modules\Identity\Support;

/**
 * Titles such as "Dr." have a field of their own: a name that starts with one is sorted and printed wrongly.
 * Members choose their title themselves. A certificate prints it only after a check (Shared\Contracts\CheckedTitles).
 */
final class PersonTitle
{
    /** Academic titles only. "Mr." or "Ms." would say something about gender, which we do not ask. */
    public const OPTIONS = ['Dr.', 'Prof.', 'Prof. Dr.', 'Assoc. Prof.', 'Assoc. Prof. Dr.', 'Asst. Prof.', 'Asst. Prof. Dr.'];

    /** Titles before a name, also several of them ("Prof. Dr. med."). Short words that are also names count only with a dot. */
    private const BEFORE = '/^(?:(?:(?:assoc|asst|assist|associate|assistant|adj)\.?\s*(?=prof))|(?:prof|professor|professeur|profesor|dr|doctor|docteur|mr|mrs|ms|miss|mx)(?:\.\s*|\s+)|(?:er|eng|engr|ing|dipl|sir|hon|rev|проф|др)\.\s*|д-р\s+|(?:med|rer|nat|phil|habil|jur|h\.\s?c)\.\s*)+/iu';

    public static function strip(string $name): string
    {
        return trim((string) preg_replace(self::BEFORE, '', trim($name)));
    }

    /**
     * Takes a title out of a name as somebody typed it.
     *
     * @return array{title: string|null, given: string, family: string|null}
     */
    public static function split(string $given, ?string $family): array
    {
        $given = trim($given);
        $family = trim((string) $family);
        // The space lets a title that fills the whole field ("Dr") count as one.
        preg_match(self::BEFORE, $given.' ', $found);
        $rest = trim(substr($given, strlen($found[0] ?? '')));

        if ($rest === '') {
            if ($family === '') {
                return ['title' => null, 'given' => $given, 'family' => null]; // nothing else to call this person
            }
            // Only the title stood in the first field, so the second one holds the whole name.
            [$rest, $family] = array_pad(preg_split('/\s+/u', $family, 2) ?: [], 2, '');
        }

        return ['title' => $found === [] ? null : self::known($found[0]), 'given' => $rest, 'family' => $family === '' ? null : $family];
    }

    /**
     * The professor's title that belongs to a position such as "Associate Professor of Chemistry". Null for any other
     * position, also "Adjunct Professor", "Visiting Professor" and "Assistant to Professor Lee".
     */
    public static function rankOf(string $position): ?string
    {
        $found = preg_match('/(?:^|[,;\/&]|\band\b)\s*(?:(?:full|senior|distinguished|tenured|university)\s+)*(assoc(?:iate|\.)?|ass(?:istan)?t\.?)?\s*prof(?:essor\b|\.|$)/iu', trim($position), $m);

        return match (true) {
            $found !== 1 => null,
            ($m[1] ?? '') === '' => 'Prof.',
            stripos($m[1], 'assoc') === 0 => 'Assoc. Prof.',
            default => 'Asst. Prof.',
        };
    }

    private static function known(string $typed): ?string
    {
        $typed = mb_strtolower($typed);
        $rank = match (true) {
            preg_match('/prof|проф/u', $typed) !== 1 => null,
            str_contains($typed, 'assoc') => 'Assoc. Prof.',
            preg_match('/ass(is)?t/', $typed) === 1 => 'Asst. Prof.',
            default => 'Prof.',
        };
        $doctor = preg_match('/\b(dr|doctor|docteur|др|д-р)\b/u', $typed) === 1 ? 'Dr.' : null;

        return implode(' ', array_filter([$rank, $doctor])) ?: null;
    }
}
