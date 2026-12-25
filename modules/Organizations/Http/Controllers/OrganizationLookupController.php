<?php

namespace Modules\Organizations\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Models\RorRecord;
use Modules\Integrations\Ror\RorDirectory;
use Modules\Organizations\Models\Organization;
use Symfony\Component\Intl\Countries;

/**
 * Autocomplete for organization pickers (members only). Returns public
 * (active) organizations and institutions in the local copy of ROR. It makes
 * no request to another service. Picking a ROR result makes a page only when
 * the member saves the form.
 */
class OrganizationLookupController
{
    private const LIMIT = 10;

    public function __invoke(Request $request, RorDirectory $ror): JsonResponse
    {
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';

        $results = Organization::query()->public()
            ->where(fn ($w) => $w->where('official_name', 'like', $like)->orWhere('short_name', 'like', $like))
            ->orderBy('official_name')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Organization $o) => $this->page($o));

        $records = $ror->search($q, self::LIMIT);
        $holders = LinkedIdentifier::query()->whereIn('exclusive_key', $records->map(fn (RorRecord $r) => LinkedIdentifier::exclusiveKey('ror', $r->ror_id)))
            ->pluck('organization_id', 'value');
        $pages = Organization::query()->public()->whereIn('id', $holders)->get()->keyBy('id');

        foreach ($records as $record) {
            if (! $holders->has($record->ror_id)) {
                $results->push(['ulid' => null, 'ror_id' => $record->ror_id, 'name' => $record->name, 'location' => $this->location($record->city, $record->country_code)]);
            } elseif ($page = $pages->get($holders[$record->ror_id])) {
                $results->push($this->page($page)); // found by one of its other names
            }
        }

        return response()->json($results->unique(fn (array $r) => $r['ulid'] ?? $r['ror_id'])->take(self::LIMIT)->values());
    }

    /** @return array{ulid: string|null, ror_id: string|null, name: string, location: string} */
    private function page(Organization $o): array
    {
        return ['ulid' => $o->ulid, 'ror_id' => null, 'name' => $o->official_name, 'location' => $this->location($o->city, $o->country_code)];
    }

    private function location(?string $city, ?string $country): string
    {
        return implode(', ', array_filter([$city, $country && Countries::exists($country) ? Countries::getName($country) : $country]));
    }
}
