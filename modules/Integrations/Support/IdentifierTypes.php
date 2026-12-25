<?php

namespace Modules\Integrations\Support;

use Modules\Integrations\Models\LinkedIdentifier;

/** The identifier types that people or organizations can add, from config/identifiers.php. */
final class IdentifierTypes
{
    /** @param array<string, array<string, mixed>> $types */
    private function __construct(private readonly array $types) {}

    public static function person(): self
    {
        return new self(config('identifiers.person'));
    }

    /** Some types fit only some kinds of organization (ISSNs: journals). Null = every type. */
    public static function organization(?string $organizationType = null): self
    {
        return new self(array_filter(
            config('identifiers.organization'),
            fn (array $type) => $organizationType === null || ! isset($type['only']) || in_array($organizationType, $type['only'], true),
        ));
    }

    /** @return array<string, string> type => label */
    public function labels(): array
    {
        return array_map(fn (array $type) => $type['label'], $this->types);
    }

    /** @return array<string, string> type => what to enter */
    public function examples(): array
    {
        return array_map(fn (array $type) => $type['example'], $this->types);
    }

    public function has(string $type): bool
    {
        return isset($this->types[$type]);
    }

    public function isSingle(string $type): bool
    {
        return $this->types[$type]['single'] ?? false;
    }

    /** @return array<int, string> types that belong to one holder at a time */
    public function exclusive(): array
    {
        return array_keys(array_filter($this->types, fn (array $type) => $type['exclusive'] ?? false));
    }

    /** The key that only one holder can have, or null for types that can be shared. */
    public function exclusiveKey(string $type, string $value): ?string
    {
        // Print and online ISSNs are one kind of number, so they share a key.
        return in_array($type, $this->exclusive(), true) ? LinkedIdentifier::exclusiveKey($this->types[$type]['key'] ?? $type, $value) : null;
    }

    /** The form that is stored, or null when the input does not fit the type. */
    public function normalise(string $type, string $input): ?string
    {
        $definition = $this->types[$type] ?? null;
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

        if (isset($definition['check'])) {
            $value = str_replace([' ', '-'], '', $value);
            if (! CheckDigits::valid($definition['check'], $value)) {
                return null;
            }
        }
        if (isset($definition['group'])) {
            $value = implode('-', str_split($value, $definition['group']));
        }
        if ($type === 'website' && ! filter_var($value, FILTER_VALIDATE_URL)) {
            return null;
        }

        return ($definition['prefix'] ?? '').$value;
    }

    public function url(string $type, string $value): ?string
    {
        return isset($this->types[$type]) ? str_replace('{value}', $value, $this->types[$type]['url']) : null;
    }
}
