<?php

namespace Modules\Integrations\Registries;

use Modules\Integrations\Journals\JournalList;
use Modules\Integrations\Support\IdentifierTypes;

/**
 * Finds a journal by ISSN: first in our copy of Crossref's list, then at Crossref and OpenAlex. A match shows that the
 * ISSN exists. It says nothing about the journal's quality or who owns it.
 */
final class JournalRegistry
{
    public function __construct(private readonly RegistryClient $client, private readonly JournalList $list) {}

    /**
     * @return array{source: string, name: string, publisher: string|null, website: string|null, issn_print: string|null, issn_online: string|null}|null
     *
     * @throws RegistryUnavailable when a registry could not answer and no other one knows the ISSN
     */
    public function find(string $issn): ?array
    {
        if ($journal = $this->list->find($issn)) {
            return $journal;
        }

        $unavailable = null;
        foreach ([$this->crossref(...), $this->openAlex(...)] as $registry) {
            try {
                if ($journal = $registry($issn)) {
                    return $journal;
                }
            } catch (RegistryUnavailable $e) {
                $unavailable = $e;
            }
        }

        return $unavailable ? throw $unavailable : null;
    }

    /** @return array{source: string, name: string, publisher: string|null, website: string|null, issn_print: string|null, issn_online: string|null}|null */
    private function crossref(string $issn): ?array
    {
        $record = $this->client->get('crossref', '/journals/'.$issn)['message'] ?? null;
        $name = RegistryClient::text($record['title'] ?? null);
        if ($name === null) {
            return null;
        }

        $numbers = ['print' => null, 'electronic' => null];
        foreach (is_array($record['issn-type'] ?? null) ? $record['issn-type'] : [] as $entry) {
            $type = $entry['type'] ?? null;
            $value = is_string($entry['value'] ?? null) ? IdentifierTypes::organization()->normalise('issn_print', $entry['value']) : null;
            if (is_string($type) && array_key_exists($type, $numbers)) {
                $numbers[$type] ??= $value;
            }
        }

        return [
            'source' => 'Crossref', 'name' => $name, 'publisher' => RegistryClient::text($record['publisher'] ?? null), 'website' => null,
            'issn_print' => $numbers['print'], 'issn_online' => $numbers['electronic'],
        ];
    }

    /** @return array{source: string, name: string, publisher: string|null, website: string|null, issn_print: string|null, issn_online: string|null}|null */
    private function openAlex(string $issn): ?array
    {
        $record = $this->client->get('openalex', '/sources/issn:'.$issn, ['select' => 'id,display_name,type,host_organization_name,homepage_url']);
        $name = RegistryClient::text($record['display_name'] ?? null);

        // OpenAlex does not say which ISSN is the print one.
        return $name === null ? null : [
            'source' => 'OpenAlex', 'name' => $name, 'publisher' => RegistryClient::text($record['host_organization_name'] ?? null),
            'website' => RegistryClient::website($record['homepage_url'] ?? null), 'issn_print' => null, 'issn_online' => null,
        ];
    }
}
