<?php

namespace Modules\Integrations\Registries;

use Modules\Integrations\Support\IdentifierTypes;

/**
 * Companies in GLEIF, the register of Legal Entity Identifiers. Sole traders
 * are left out: those records are about a person.
 */
final class CompanyRegistry
{
    private const CATEGORIES = ['GENERAL', 'RESIDENT_GOVERNMENT_ENTITY', 'INTERNATIONAL_ORGANIZATION'];

    public function __construct(private readonly RegistryClient $client) {}

    /**
     * @return array<int, array{source: string, name: string, city: string|null, country_code: string|null, lei: string, active: bool}>
     *
     * @throws RegistryUnavailable
     */
    public function search(string $name): array
    {
        $found = $this->client->get('gleif', '/lei-records', [
            'filter[entity.legalName]' => mb_substr($name, 0, 150),
            'filter[entity.status]' => 'ACTIVE',
            'filter[entity.category]' => implode(',', self::CATEGORIES),
            'page[size]' => 10,
        ]);

        return array_values(array_filter(array_map($this->company(...), is_array($found['data'] ?? null) ? $found['data'] : [])));
    }

    /**
     * @return array{source: string, name: string, city: string|null, country_code: string|null, lei: string, active: bool}|null
     *
     * @throws RegistryUnavailable
     */
    public function find(string $lei): ?array
    {
        return $this->company($this->client->get('gleif', '/lei-records/'.$lei)['data'] ?? null);
    }

    /** @return array{source: string, name: string, city: string|null, country_code: string|null, lei: string, active: bool}|null */
    private function company(mixed $record): ?array
    {
        $entity = $record['attributes']['entity'] ?? null;
        $name = RegistryClient::text($entity['legalName']['name'] ?? null);
        $lei = is_string($record['attributes']['lei'] ?? null) ? IdentifierTypes::organization()->normalise('lei', $record['attributes']['lei']) : null;
        if ($name === null || $lei === null || ! in_array($entity['category'] ?? null, self::CATEGORIES, true)) {
            return null;
        }
        $address = $entity['headquartersAddress'] ?? $entity['legalAddress'] ?? [];
        $country = $address['country'] ?? null;

        return [
            'source' => 'GLEIF', 'name' => $name, 'lei' => $lei, 'active' => ($entity['status'] ?? null) === 'ACTIVE',
            'city' => RegistryClient::text($address['city'] ?? null, 100),
            'country_code' => is_string($country) && preg_match('/^[A-Z]{2}$/', $country) ? $country : null,
        ];
    }
}
