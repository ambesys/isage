<?php

namespace Modules\Profiles\Services;

use Symfony\Component\Intl\Countries;

/**
 * Turns the public part of an ORCID record into the same suggestions as a résumé.
 * Publications are not here: the Publications page finds them by the iD.
 *
 * @phpstan-import-type Item from ResumeReader
 */
class OrcidReader
{
    public function __construct(private readonly ResumeReader $resume) {}

    /**
     * @param  array<string, mixed>  $record
     * @return array{basics: array<string, string>, interests: list<string>, items: list<Item>}
     */
    public function read(array $record): array
    {
        $basics = [];
        $about = trim((string) data_get($record, 'person.biography.content'));
        if ($about !== '') {
            $basics['bio'] = mb_substr($about, 0, 5000);
        }
        $country = (string) data_get($record, 'person.addresses.address.0.country.value');
        if (Countries::exists($country)) {
            $basics['country_code'] = $country;
        }
        $words = array_map(fn ($word) => trim((string) $word), data_get($record, 'person.keywords.keyword.*.content') ?? []);

        return [
            'basics' => $basics,
            'interests' => array_slice(array_values(array_unique(array_filter($words, fn (string $w) => mb_strlen($w) >= 2 && mb_strlen($w) <= 80))), 0, ProfileInterests::MAX),
            'items' => [
                ...$this->jobs([...$this->entries($record, 'employments', 'employment'), ...$this->entries($record, 'invited-positions', 'invited-position')]),
                ...$this->degrees([...$this->entries($record, 'educations', 'education'), ...$this->entries($record, 'qualifications', 'qualification')]),
                ...$this->awards($this->entries($record, 'distinctions', 'distinction')),
                ...$this->memberships($this->entries($record, 'memberships', 'membership')),
                ...$this->resume->links(implode("\n", data_get($record, 'person.researcher-urls.researcher-url.*.url.value') ?? [])),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $record
     * @return list<array{title: string, department: ?string, organization: array{ulid: null, ror_id: ?string, name: string}, country: ?string, from: array{?string, ?string}, to: array{?string, ?string}}>
     */
    private function entries(array $record, string $list, string $kind): array
    {
        $out = [];
        foreach (data_get($record, "activities-summary.{$list}.affiliation-group") ?? [] as $group) {
            // A group holds the same entry from several sources. The first is the member's preferred one.
            $entry = data_get($group, "summaries.0.{$kind}-summary");
            $name = trim((string) data_get($entry, 'organization.name'));
            if ($name === '') {
                continue;
            }
            $ror = data_get($entry, 'organization.disambiguated-organization.disambiguation-source') === 'ROR'
                ? (string) data_get($entry, 'organization.disambiguated-organization.disambiguated-organization-identifier') : null;
            $country = (string) data_get($entry, 'organization.address.country');
            $date = fn (string $which) => [data_get($entry, "{$which}.year.value"), data_get($entry, "{$which}.month.value")];
            $out[] = [
                'title' => mb_substr(trim((string) data_get($entry, 'role-title')), 0, 200),
                'department' => mb_substr(trim((string) data_get($entry, 'department-name')), 0, 200) ?: null,
                'organization' => ['ulid' => null, 'ror_id' => $ror, 'name' => mb_substr($name, 0, 300)],
                'country' => Countries::exists($country) ? $country : null,
                'from' => $date('start-date'), 'to' => $date('end-date'),
            ];
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return list<Item>
     */
    private function jobs(array $entries): array
    {
        return array_map(function (array $e) {
            $current = $e['to'][0] === null;
            $dates = ['start_date' => $this->month($e['from']), 'end_date' => $this->month($e['to']), 'is_current' => $current];
            $item = $current
                ? ['section' => 'affiliations', 'data' => ['organization' => $e['organization'], 'department' => $e['department'], 'position_title' => $e['title']] + $dates]
                : ['section' => 'experience', 'data' => ['experience_type' => $this->resume->kind($e['title']), 'title' => $e['title'], 'organization' => $e['organization']] + $dates + ['description' => $e['department']]];

            return $item + match (true) {
                $e['title'] === '' => $this->incomplete('position'),
                ($e['from'][0] !== null && $e['from'][1] === null) || ($e['to'][0] !== null && $e['to'][1] === null) => ['note' => ResumeReader::JANUARY],
                default => [],
            };
        }, $entries);
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return list<Item>
     */
    private function degrees(array $entries): array
    {
        return array_map(fn (array $e) => ['section' => 'qualifications', 'data' => [
            'degree_level' => $this->resume->level($e['title']) ?? 'other', 'degree_name' => $e['title'], 'field_of_study' => $e['department'],
            'institution' => $e['organization'], 'country_code' => $e['country'],
            'start_year' => $this->year($e['from']), 'end_year' => $this->year($e['to']), 'thesis_title' => null,
        ]] + ($e['title'] === '' ? $this->incomplete('degree') : []), $entries);
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return list<Item>
     */
    private function awards(array $entries): array
    {
        return array_map(fn (array $e) => ['section' => 'awards', 'data' => [
            'title' => $e['title'], 'awarding_body' => mb_substr($e['organization']['name'], 0, 200), 'year' => $this->year($e['from']), 'description' => null,
        ]] + ($e['title'] === '' ? $this->incomplete('award') : []), $entries);
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return list<Item>
     */
    private function memberships(array $entries): array
    {
        return array_map(fn (array $e) => ['section' => 'memberships', 'data' => [
            'body_name' => $e['organization']['name'], 'membership_role' => mb_substr($e['title'], 0, 150) ?: null, 'since_year' => $this->year($e['from']),
        ]], $entries);
    }

    /** @return array{note: string, incomplete: true} */
    private function incomplete(string $what): array
    {
        return ['note' => "ORCID does not name the {$what}. Add it under Edit if you want to use this entry.", 'incomplete' => true];
    }

    /** @param array{?string, ?string} $date */
    private function month(array $date): ?string
    {
        return $date[0] === null ? null : sprintf('%04d-%02d', (int) $date[0], (int) ($date[1] ?? 1) ?: 1);
    }

    /** @param array{?string, ?string} $date */
    private function year(array $date): ?int
    {
        return $date[0] === null ? null : (int) $date[0];
    }
}
