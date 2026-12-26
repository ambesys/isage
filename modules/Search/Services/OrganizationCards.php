<?php

namespace Modules\Search\Services;

use Illuminate\Support\Collection;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Organizations\Models\Organization;

/** What a directory shows of each organization. */
class OrganizationCards
{
    /**
     * @param  Collection<int, covariant \Illuminate\Database\Eloquent\Model>  $organizations
     * @return Collection<int, array{name: string, url: string, logo: string|null, initial: string, type: string, location: string, issn: string|null, verified: bool, claimed: bool}>
     */
    public function for(Collection $organizations): Collection
    {
        $organizations = $organizations->filter(fn ($o) => $o instanceof Organization)->values();
        $ids = $organizations->pluck('id')->all();
        $claimed = Organization::query()->claimed()->whereKey($ids)->pluck('id')->flip();
        $issns = LinkedIdentifier::query()->whereIn('organization_id', $ids)->where('type', 'like', 'issn%')->whereNotIn('status', LinkedIdentifier::HIDDEN)
            ->orderBy('id')->get(['organization_id', 'value'])->groupBy('organization_id');

        return $organizations->map(fn (Organization $o): array => [
            'name' => $o->official_name,
            'url' => route('organizations.show', $o->slug),
            'logo' => $o->loadMissing('logo')->logo?->url(),
            'initial' => mb_strtoupper(mb_substr($o->official_name, 0, 1)),
            'type' => $o->type->name,
            'location' => implode(', ', array_filter([$o->city, $o->countryName()])),
            'issn' => $issns->get($o->id)?->pluck('value')->implode(', '),
            'verified' => $claimed->has($o->id) && $o->verification_status === 'verified',
            'claimed' => $claimed->has($o->id),
        ]);
    }
}
