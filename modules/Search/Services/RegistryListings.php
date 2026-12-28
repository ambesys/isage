<?php

namespace Modules\Search\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Integrations\Journals\JournalList;
use Modules\Integrations\Journals\JournalListSync;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Models\RorRecord;
use Modules\Integrations\Ror\RorDirectory;
use Modules\Integrations\Support\IdentifierTypes;
use Symfony\Component\Intl\Countries;

/**
 * What the public registries know and this site does not have yet: institutions
 * from ROR, journals from Crossref. Only shown as the answer to a search. No
 * page exists for them until a member picks or claims one.
 */
class RegistryListings
{
    public const LIMIT = 24;

    /** directory => registry */
    private const SOURCES = ['institutions' => 'ror', 'journals' => 'crossref'];

    public function __construct(private readonly RorDirectory $ror, private readonly JournalList $journals) {}

    /** How many entries the registry behind this directory has. 0 = there is none, or it is not imported. */
    public function size(string $directory): int
    {
        return match (self::SOURCES[$directory] ?? null) {
            'ror' => Cache::remember('registry.size.ror', now()->addMinutes(10), fn () => RorRecord::query()->where('status', 'active')->count()),
            'crossref' => Cache::remember('registry.size.crossref', now()->addMinutes(10), fn () => DB::table(JournalListSync::LIVE)->count()),
            default => 0,
        };
    }

    /**
     * @param  array<string, string>  $chosen  the filters of the directory
     * @return array<int, array{name: string, details: string, number: string, link: string|null, action: string, label: string}>
     */
    public function find(string $directory, array $chosen): array
    {
        $text = $chosen['q'] ?? '';
        // The registries know neither our types nor what we have verified.
        if ($text === '' || isset($chosen['type']) || isset($chosen['status'])) {
            return [];
        }

        return match (self::SOURCES[$directory] ?? null) {
            'ror' => $this->institutions($text, $chosen['country'] ?? null),
            'crossref' => isset($chosen['country']) ? [] : $this->journals($text), // Crossref does not say the country
            default => [],
        };
    }

    /** @return array<int, array{name: string, details: string, number: string, link: string|null, action: string, label: string}> */
    private function institutions(string $text, ?string $country): array
    {
        $id = IdentifierTypes::organization()->normalise('ror', $text);
        $records = $id !== null
            ? collect([$this->ror->find($id)])->filter(fn (?RorRecord $r) => $r !== null && $r->status === 'active' && ($country === null || $r->country_code === $country))
            : $this->ror->search($text, self::LIMIT, $country);
        // Without a country no page can be made, so there is nothing to claim.
        $records = $records->filter(fn (RorRecord $r) => $r->country_code !== null);
        $here = $this->held($records->map(fn (RorRecord $r) => LinkedIdentifier::exclusiveKey('ror', $r->ror_id))->all());

        return $records->reject(fn (RorRecord $r) => isset($here[LinkedIdentifier::exclusiveKey('ror', $r->ror_id)]))
            ->map(fn (RorRecord $r) => [
                'name' => $r->name,
                'details' => implode(', ', array_filter([$r->city, Countries::exists((string) $r->country_code) ? Countries::getName((string) $r->country_code) : $r->country_code])),
                'number' => $r->ror_id,
                'link' => $r->ror_id,
                'action' => route('app.organizations.claim', ['ror' => basename($r->ror_id)]),
                'label' => 'Claim this institution',
            ])->values()->all();
    }

    /** @return array<int, array{name: string, details: string, number: string, link: string|null, action: string, label: string}> */
    private function journals(string $text): array
    {
        $types = IdentifierTypes::organization();
        $issn = $types->normalise('issn_print', $text);
        $found = collect($issn !== null ? array_filter([$this->journals->find($issn)]) : $this->journals->search($text, self::LIMIT));
        $issns = fn (array $j): array => array_values(array_filter([$j['issn_print'], $j['issn_online']]));
        $keys = fn (array $j): array => array_filter(array_map(fn (string $n) => $types->exclusiveKey('issn_print', $n), $issns($j)));
        $here = $this->held($found->flatMap($keys)->all());

        return $found->reject(fn (array $j) => array_intersect_key(array_flip($keys($j)), $here) !== [])
            ->map(fn (array $j) => [
                'name' => $j['name'],
                'details' => (string) $j['publisher'],
                'number' => 'ISSN '.implode(', ', $issns($j)),
                'link' => null,
                'action' => route('app.organizations.create', ['issn' => $issns($j)[0] ?? null]),
                'label' => 'Add this journal',
            ])->values()->all();
    }

    /**
     * Numbers that an organization here already has, also when its page is not public.
     *
     * @param  array<int, string>  $keys
     * @return array<string, int>
     */
    private function held(array $keys): array
    {
        return LinkedIdentifier::query()->whereIn('exclusive_key', $keys)->pluck('exclusive_key')->flip()->all();
    }
}
