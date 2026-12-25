<?php

namespace Modules\Integrations\Support;

/** The identifier types a person can add, from config/identifiers.php. */
final class PersonIdentifiers
{
    /** @return array<string, string> type => label */
    public static function labels(): array
    {
        return array_map(fn (array $type) => $type['label'], self::types());
    }

    /** @return array<string, string> type => what to enter */
    public static function examples(): array
    {
        return array_map(fn (array $type) => $type['example'], self::types());
    }

    public static function isSingle(string $type): bool
    {
        return self::types()[$type]['single'] ?? false;
    }

    /** The form that is stored, or null when the input does not fit the type. */
    public static function normalise(string $type, string $input): ?string
    {
        $definition = self::types()[$type] ?? null;
        $input = trim($input);
        if ($type !== 'website') {
            $input = explode('#', $input)[0];
        }
        if ($definition === null || ! preg_match($definition['pattern'], $input, $match)) {
            return null;
        }

        $value = match ($definition['case'] ?? null) {
            'upper' => mb_strtoupper($match['v']),
            'lower' => mb_strtolower($match['v']),
            default => $match['v'],
        };

        if (isset($definition['check']) && ! CheckDigits::valid($definition['check'], $value)) {
            return null;
        }

        return match ($type) {
            'orcid' => implode('-', str_split(str_replace('-', '', $value), 4)),
            'website' => filter_var($value, FILTER_VALIDATE_URL) ? $value : null,
            default => $value,
        };
    }

    public static function url(string $type, string $value): ?string
    {
        $definition = self::types()[$type] ?? null;

        return $definition ? str_replace('{value}', $value, $definition['url']) : null;
    }

    /** @return array<string, array<string, mixed>> */
    private static function types(): array
    {
        return config('identifiers.person');
    }
}
