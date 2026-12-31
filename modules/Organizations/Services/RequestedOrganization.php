<?php

namespace Modules\Organizations\Services;

use Illuminate\Http\Request;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Ror\RorDirectory;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Organizations\Models\Organization;
use Symfony\Component\Intl\Countries;

/** The organization that a link names: ?organization= for a page here, ?ror= for one that only ROR knows so far. */
class RequestedOrganization
{
    public function __construct(private readonly RorDirectory $ror) {}

    /** @return array{ulid: string|null, ror_id: string|null, name: string, type: string, place: string}|null */
    public function from(Request $request): ?array
    {
        $ulid = $request->query('organization');
        $organization = is_string($ulid) ? Organization::query()->public()->with('type')->where('ulid', $ulid)->first() : null;

        $rorId = $request->query('ror');
        $rorId = is_string($rorId) ? IdentifierTypes::organization()->normalise('ror', $rorId) : null;
        $record = $organization === null && $rorId !== null ? $this->ror->find($rorId) : null;
        if ($record !== null && ($holder = LinkedIdentifier::holderOf('ror', $record->ror_id)) !== null) {
            $organization = Organization::query()->public()->with('type')->find($holder->organization_id);
            $record = null;
        }
        if ($organization !== null) {
            return [
                'ulid' => $organization->ulid, 'ror_id' => null, 'name' => $organization->official_name, 'type' => $organization->type->name,
                'place' => implode(', ', array_filter([$organization->city, $organization->countryName()])),
            ];
        }
        if ($record === null || $record->status !== 'active' || $record->country_code === null) {
            return null;
        }

        return [
            'ulid' => null, 'ror_id' => $record->ror_id, 'name' => $record->name, 'type' => 'Listed in ROR',
            'place' => implode(', ', array_filter([$record->city, Countries::exists($record->country_code) ? Countries::getName($record->country_code) : $record->country_code])),
        ];
    }
}
