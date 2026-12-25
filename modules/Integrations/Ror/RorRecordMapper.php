<?php

namespace Modules\Integrations\Ror;

/** Turns a record of the ROR schema 2.x into a row of ror_records. */
final class RorRecordMapper
{
    public const ID_PATTERN = '#^https://ror\.org/0[a-hj-km-np-tv-z0-9]{6}[0-9]{2}$#';

    private const STATUSES = ['active', 'inactive', 'withdrawn'];

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, string|int|null>
     */
    public static function row(array $record): array
    {
        $id = $record['id'] ?? null;
        $status = $record['status'] ?? null;
        $names = array_values(array_filter((array) ($record['names'] ?? []), fn ($n) => is_array($n) && is_string($n['value'] ?? null) && trim($n['value']) !== ''));

        if (! is_string($id) || ! preg_match(self::ID_PATTERN, $id)) {
            throw new RorException('A record has no valid ROR ID.');
        }
        if (! in_array($status, self::STATUSES, true)) {
            throw new RorException("Record {$id} has no known status.");
        }
        if ($names === []) {
            throw new RorException("Record {$id} has no name.");
        }

        $display = collect($names)->first(fn ($n) => in_array('ror_display', (array) ($n['types'] ?? []), true)) ?? $names[0];
        $place = (array) data_get($record, 'locations.0.geonames_details', []);
        $country = strtoupper((string) ($place['country_code'] ?? ''));

        $row = [
            'ror_id' => $id,
            'status' => $status,
            'name' => mb_substr(trim($display['value']), 0, 500),
            'names_search' => mb_substr(collect($names)->pluck('value')->map(fn ($v) => trim($v))->unique()->implode(' | '), 0, 15000),
            'types' => self::json(array_values((array) ($record['types'] ?? []))),
            'country_code' => preg_match('/^[A-Z]{2}$/', $country) ? $country : null,
            'city' => filled($place['name'] ?? null) ? mb_substr((string) $place['name'], 0, 191) : null,
            'domains' => self::json(array_values(array_unique(array_map(fn ($d) => mb_strtolower(trim((string) $d)), (array) ($record['domains'] ?? []))))),
            'links' => self::json(self::only($record['links'] ?? [], ['type', 'value'])),
            'relationships' => self::json(self::only($record['relationships'] ?? [], ['type', 'id', 'label'])),
        ];

        // The count follows from the relationships, so it is not part of the hash.
        return $row + [
            'record_hash' => hash('sha256', self::json($row)),
            'relation_count' => count((array) ($record['relationships'] ?? [])),
        ];
    }

    /**
     * @param  array<int, string>  $keys
     * @return array<int, array<string, string>>
     */
    private static function only(mixed $items, array $keys): array
    {
        return collect((array) $items)->filter(fn ($i) => is_array($i))
            ->map(fn (array $i) => collect($keys)->mapWithKeys(fn ($k) => [$k => (string) ($i[$k] ?? '')])->all())->values()->all();
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
