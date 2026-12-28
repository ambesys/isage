<?php

namespace Modules\Integrations\Registries;

use Illuminate\Support\Collection;
use Modules\Integrations\Support\Doi;
use Modules\Integrations\Support\IdentifierTypes;

/**
 * Finds a publication by DOI in Crossref, then DataCite. Abstracts are left
 * out: most are under copyright. The names in an author list are facts about
 * the publication and never become profiles.
 *
 * @phpstan-type Author array{name: string, orcid: string|null, inverted?: string}
 * @phpstan-type Record array{doi: string, source: string, type: string, title: string, container: string|null, publisher: string|null, published_on: string|null, year: int|null, volume: string|null, issue: string|null, pages: string|null, language: string|null, license: string|null, license_url: string|null, is_retracted: bool, role: string, authors: list<Author>}
 */
final class PublicationRegistry
{
    /** Longest author list that is kept. Some physics papers name thousands. */
    public const MAX_AUTHORS = 5000;

    private const CROSSREF_TYPES = [
        'journal-article' => 'journal_article', 'proceedings-article' => 'conference_paper', 'proceedings' => 'proceedings',
        'book' => 'book', 'monograph' => 'book', 'edited-book' => 'book', 'reference-book' => 'book',
        'book-chapter' => 'book_chapter', 'book-section' => 'book_chapter', 'book-part' => 'book_chapter', 'reference-entry' => 'book_chapter',
        'report' => 'report', 'report-component' => 'report', 'dissertation' => 'thesis', 'posted-content' => 'preprint', 'dataset' => 'dataset',
        'standard' => 'other', 'peer-review' => 'other', 'other' => 'other',
    ];

    private const DATACITE_TYPES = [
        'JournalArticle' => 'journal_article', 'DataPaper' => 'journal_article', 'ConferencePaper' => 'conference_paper', 'ConferenceProceeding' => 'proceedings',
        'Book' => 'book', 'BookChapter' => 'book_chapter', 'Report' => 'report', 'Dissertation' => 'thesis', 'Preprint' => 'preprint',
        'Dataset' => 'dataset', 'Software' => 'software', 'ComputationalNotebook' => 'software', 'Text' => 'other', 'Other' => 'other',
        'Collection' => 'dataset', 'Model' => 'other', 'Workflow' => 'other', 'PeerReview' => 'other', 'Audiovisual' => 'other', 'Image' => 'other',
    ];

    public function __construct(private readonly RegistryClient $client) {}

    /**
     * @return Record|null null when neither registry has it, or it is not a publication
     *
     * @throws RegistryUnavailable
     */
    public function find(string $doi, bool $fresh = false): ?array
    {
        $unavailable = null;
        try {
            $record = $this->client->get('crossref', '/works/'.rawurlencode($doi), reduce: fn (array $body) => ['record' => $this->crossref($doi, $body['message'] ?? [])], fresh: $fresh);
            if ($record !== null) {
                return $record['record'];
            }
        } catch (RegistryUnavailable $e) {
            $unavailable = $e;
        }

        $record = $this->client->get('datacite', '/dois/'.rawurlencode($doi), reduce: fn (array $body) => ['record' => $this->dataCite($doi, $body['data']['attributes'] ?? [])], fresh: $fresh);

        // Not in DataCite says nothing when Crossref could not answer.
        return $record === null && $unavailable !== null ? throw $unavailable : $record['record'] ?? null;
    }

    /**
     * @param  array<string, mixed>  $work
     * @return Record|null
     */
    private function crossref(string $doi, array $work): ?array
    {
        $type = self::CROSSREF_TYPES[$work['type'] ?? ''] ?? null;
        $title = RegistryClient::text($work['title'][0] ?? null, 1000);
        if ($type === null || $title === null) {
            return null; // a journal, a figure or a grant, for example
        }
        if ($subtitle = RegistryClient::text($work['subtitle'][0] ?? null, 500)) {
            $title = str_contains(mb_strtolower($title), mb_strtolower($subtitle)) ? $title : mb_substr("{$title}: {$subtitle}", 0, 1000);
        }

        $people = fn (string $key) => $this->authors($this->rows($work[$key] ?? [])->map(fn (array $a) => [
            'name' => ($a['name'] ?? null) ?: trim(($a['given'] ?? '').' '.($a['family'] ?? '')), 'orcid' => $a['ORCID'] ?? null,
            'family' => ($a['name'] ?? null) ? null : $a['family'] ?? null, 'given' => $a['given'] ?? null,
        ])->all());
        $authors = $people('author');
        $parts = $work['issued']['date-parts'][0] ?? [];

        return [
            'doi' => Doi::normalise((string) ($work['DOI'] ?? '')) ?? $doi, 'source' => 'Crossref', 'type' => $type, 'title' => $title,
            'container' => RegistryClient::text($work['container-title'][0] ?? null, 500), 'publisher' => RegistryClient::text($work['publisher'] ?? null),
            'volume' => RegistryClient::text($work['volume'] ?? null, 50), 'issue' => RegistryClient::text($work['issue'] ?? null, 50),
            'pages' => RegistryClient::text($work['page'] ?? $work['article-number'] ?? null, 50), 'language' => $this->language($work['language'] ?? null),
            'is_retracted' => $this->rows($work['updated-by'] ?? [])->contains(fn (array $u) => in_array($u['type'] ?? null, ['retraction', 'withdrawal', 'removal'], true)),
            'role' => $authors === [] ? 'editor' : 'author', 'authors' => $authors === [] ? $people('editor') : $authors,
        ] + $this->date($parts) + $this->license($this->rows($work['license'] ?? [])
            // An embargoed licence does not count before it starts.
            ->reject(fn (array $l) => ($l['start']['timestamp'] ?? 0) > now()->getTimestampMs())->pluck('URL')->all());
    }

    /**
     * @param  array<string, mixed>  $item
     * @return Record|null
     */
    private function dataCite(string $doi, array $item): ?array
    {
        $type = self::DATACITE_TYPES[$item['types']['resourceTypeGeneral'] ?? ''] ?? null;
        $title = RegistryClient::text($item['titles'][0]['title'] ?? null, 1000);
        if ($type === null || $title === null) {
            return null;
        }

        $issued = $this->rows($item['dates'] ?? [])->firstWhere('dateType', 'Issued')['date'] ?? null;
        $date = $this->date(is_string($issued) && preg_match('/^\d{4}(-\d{2}){0,2}$/', $issued) ? array_map('intval', explode('-', $issued)) : [$item['publicationYear'] ?? null]);
        $publisher = $item['publisher'] ?? null;

        return [
            'doi' => Doi::normalise((string) ($item['doi'] ?? '')) ?? $doi, 'source' => 'DataCite', 'type' => $type, 'title' => $title,
            'container' => RegistryClient::text($item['container']['title'] ?? null, 500),
            'publisher' => RegistryClient::text(is_array($publisher) ? $publisher['name'] ?? null : $publisher),
            'volume' => RegistryClient::text($item['container']['volume'] ?? null, 50), 'issue' => RegistryClient::text($item['container']['issue'] ?? null, 50),
            'pages' => null, 'language' => $this->language($item['language'] ?? null), 'is_retracted' => false, 'role' => 'author',
            'authors' => $this->authors($this->rows($item['creators'] ?? [])->map(fn (array $a) => [
                'name' => trim(($a['givenName'] ?? '').' '.($a['familyName'] ?? '')) ?: ($a['name'] ?? null),
                'orcid' => $this->rows($a['nameIdentifiers'] ?? [])->firstWhere('nameIdentifierScheme', 'ORCID')['nameIdentifier'] ?? null,
                'family' => $a['familyName'] ?? null, 'given' => $a['givenName'] ?? null,
            ])->all()),
        ] + $date + $this->license($this->rows($item['rightsList'] ?? [])->pluck('rightsUri')->all());
    }

    /**
     * The well-formed rows of a list. Registries do not always keep to their own format.
     *
     * @return Collection<int, array<mixed>>
     */
    private function rows(mixed $list): Collection
    {
        return new Collection(array_values(array_filter(is_array($list) ? $list : [], is_array(...))));
    }

    /**
     * @param  array<int, array<mixed>>  $people
     * @return list<Author>
     */
    private function authors(array $people): array
    {
        $authors = [];
        foreach (array_slice($people, 0, self::MAX_AUTHORS) as $person) {
            if ($name = RegistryClient::text($person['name'] ?? null)) {
                [$family, $given] = [RegistryClient::text($person['family'] ?? null), RegistryClient::text($person['given'] ?? null)];
                $authors[] = ['name' => $name, 'orcid' => is_string($person['orcid'] ?? null) ? IdentifierTypes::person()->normalise('orcid', $person['orcid']) : null]
                    // For reference lists, "Family, Given". A name alone does not say where the family name starts.
                    + ($family !== null && $given !== null ? ['inverted' => "{$family}, {$given}"] : []);
            }
        }

        return $authors;
    }

    /**
     * Often only the year is known, or the year and month.
     *
     * @return array{published_on: string|null, year: int|null}
     */
    private function date(mixed $parts): array
    {
        [$year, $month, $day] = array_pad(array_values((array) $parts), 3, null);
        $year = is_numeric($year) && $year >= 1400 && $year <= now()->year + 2 ? (int) $year : null;

        return ['year' => $year, 'published_on' => $year && $month && $day && checkdate((int) $month, (int) $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null];
    }

    /**
     * Only Creative Commons licences are named. Anything else stays unknown.
     *
     * @param  array<int, mixed>  $urls
     * @return array{license: string|null, license_url: string|null}
     */
    private function license(array $urls): array
    {
        foreach ($urls as $url) {
            if (is_string($url) && preg_match('~^https?://creativecommons\.org/(licenses|publicdomain)/(by(?:-nc)?(?:-nd|-sa)?|zero|mark)/(\d\.\d)~i', $url, $m)) {
                $code = strtolower($m[2]);
                $name = ['zero' => 'CC0', 'mark' => 'Public Domain Mark'][$code] ?? 'CC '.strtoupper($code);

                return ['license' => "{$name} {$m[3]}", 'license_url' => 'https://creativecommons.org/'.strtolower($m[1])."/{$code}/{$m[3]}/"];
            }
        }

        return ['license' => null, 'license_url' => null];
    }

    private function language(mixed $code): ?string
    {
        return is_string($code) && preg_match('/^[a-z]{2}(?=$|-)/i', $code, $match) ? strtolower($match[0]) : null;
    }
}
