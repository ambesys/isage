<?php

namespace Modules\Organizations\Ror;

use Modules\Integrations\Models\RorRecord;
use Modules\Organizations\Models\Organization;
use Symfony\Component\Intl\Countries;

/** The organization fields that ROR supplies. */
final class RorFields
{
    public const LABELS = ['official_name' => 'Official name', 'country_code' => 'Country', 'city' => 'City', 'website_url' => 'Website'];

    /** @return array<string, string|null> */
    public static function of(RorRecord $record): array
    {
        $website = collect($record->links)->firstWhere('type', 'website')['value'] ?? null;

        return [
            'official_name' => mb_substr($record->name, 0, 300),
            'country_code' => $record->country_code,
            'city' => $record->city === null ? null : mb_substr($record->city, 0, 100),
            'website_url' => is_string($website) && preg_match('#^https?://[^\s"<>]+$#i', $website) && strlen($website) <= 500 ? $website : null,
        ];
    }

    /**
     * Changes in words, for the screens that ask about them.
     *
     * @param  array<string, array{from: string|null, to: string}>  $changes
     * @return array<int, array{field: string, label: string, from: string|null, to: string}>
     */
    public static function describe(array $changes): array
    {
        $say = fn (string $field, ?string $value) => $field === 'country_code' && $value && Countries::exists($value) ? Countries::getName($value) : $value;

        return array_map(fn (string $field, array $c) => [
            'field' => $field, 'label' => self::LABELS[$field], 'from' => $say($field, $c['from']), 'to' => (string) $say($field, $c['to']),
        ], array_keys($changes), $changes);
    }

    /** @return array<string, string|null> */
    public static function current(Organization $organization): array
    {
        return array_map(fn ($v) => $v === null ? null : (string) $v, $organization->only(array_keys(self::LABELS)));
    }
}
