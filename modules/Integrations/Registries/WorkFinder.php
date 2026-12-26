<?php

namespace Modules\Integrations\Registries;

use Modules\Integrations\Support\Doi;

/** Asks OpenAlex which works exist for an ORCID iD, and what a work is about. */
final class WorkFinder
{
    public const PAGE = 100;

    public function __construct(private readonly RegistryClient $client) {}

    /**
     * Newest first. Anyone can type an ORCID iD, so the result is a suggestion.
     *
     * @return array{total: int, works: array<int, array{doi: string, title: string, year: int|null}>}
     *
     * @throws RegistryUnavailable
     */
    public function byOrcid(string $orcid, int $page = 1): array
    {
        return $this->client->get('openalex', '/works', [
            'filter' => "author.orcid:{$orcid},has_doi:true", 'sort' => 'publication_date:desc', 'select' => 'doi,title,publication_year',
            'per-page' => self::PAGE, 'page' => $page,
        ], function (array $body): array {
            $works = [];
            foreach (is_array($body['results'] ?? null) ? $body['results'] : [] as $work) {
                $doi = is_string($work['doi'] ?? null) ? Doi::normalise($work['doi']) : null;
                $title = RegistryClient::text($work['title'] ?? null, 500);
                if ($doi !== null && $title !== null) {
                    $works[$doi] = ['doi' => $doi, 'title' => $title, 'year' => is_int($work['publication_year'] ?? null) ? $work['publication_year'] : null];
                }
            }

            return ['total' => (int) ($body['meta']['count'] ?? 0), 'works' => array_values($works)];
        }) ?? ['total' => 0, 'works' => []];
    }

    /**
     * @return array<int, string> OpenAlex topic IDs, best match first; empty when OpenAlex does not have the work
     *
     * @throws RegistryUnavailable
     */
    public function topics(string $doi): array
    {
        $record = $this->client->get('openalex', '/works/doi:'.rawurlencode($doi), ['select' => 'topics'], function (array $body): array {
            $ids = array_map(fn (mixed $topic) => is_array($topic) && is_string($topic['id'] ?? null) ? basename($topic['id']) : null, is_array($body['topics'] ?? null) ? $body['topics'] : []);

            return ['topics' => array_values(array_unique(array_filter($ids)))];
        });

        return $record['topics'] ?? [];
    }
}
