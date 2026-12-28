<?php

namespace Modules\Verification\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Organizations\Domains\AffiliationDomains;
use Modules\Organizations\Models\Organization;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Models\ProfileItem;
use Modules\Profiles\Services\ProfileItems;
use Modules\Publications\Models\PublicationClaim;
use Modules\Verification\Enums\ClaimType;

/**
 * The member's own profile items that a claim can be about.
 */
class ClaimTargets
{
    public function __construct(private readonly ProfileItems $items, private readonly AffiliationDomains $domains) {}

    /** @return array<string, array<int, array<string, mixed>>> claim type => items */
    public function forUser(User $user): array
    {
        $out = [];
        foreach (ClaimType::documentTypes() as $type) {
            $out[$type->value] = $this->owned($type, $user)->get()->map(fn (ProfileItem|PublicationClaim $item) => $this->describe($type, $item))->values()->all();
        }

        return $out;
    }

    public function resolve(ClaimType $type, string $ulid, User $user): ProfileItem|PublicationClaim
    {
        return $this->owned($type, $user)->where('ulid', $ulid)->firstOrFail();
    }

    /** @return Builder<covariant ProfileItem|PublicationClaim> */
    private function owned(ClaimType $type, User $user): Builder
    {
        if ($type === ClaimType::Authorship) {
            return PublicationClaim::query()->with(['publication', 'author'])->where('user_id', $user->id)->latest('id');
        }

        /** @var class-string<ProfileItem> $model */
        $model = $type->claimableModel() ?? abort(404);

        return $model::query()->where('user_id', $user->id)->orderBy('sort_order');
    }

    /** Inside a transaction: the entry cannot change while its request is being created. */
    public function lock(ProfileItem|PublicationClaim $item): void
    {
        $now = $item->newQuery()->lockForUpdate()->find($item->getKey());
        if ($now?->getRawOriginal() != $item->getRawOriginal()) {
            throw ValidationException::withMessages(['target' => 'This entry was just changed. Please look at it and try again.']);
        }
    }

    public function summary(ClaimType $type, Model $item): string
    {
        if ($item instanceof Organization) {
            return Str::limit($item->official_name, 300, '');
        }

        if ($item instanceof PublicationClaim) {
            return Str::limit($item->publication->title, 180).' ('.implode(', ', array_filter([$item->publication->year, 'listed as '.Str::limit($item->author->name, 80)])).')';
        }

        if (! $item instanceof ProfileItem) {
            return $type->label();
        }

        $s = $this->items->summary($item, (string) $type->profileSection());

        return Str::limit(implode(', ', array_filter([$s['title'], $s['subtitle'], $s['meta']])), 300, '');
    }

    /** @return array<string, mixed> */
    private function describe(ClaimType $type, ProfileItem|PublicationClaim $item): array
    {
        $org = $item instanceof OrganizationAffiliation && $item->getAttribute('organization_id')
            ? Organization::query()->find($item->getAttribute('organization_id'))
            : null;

        return [
            'ulid' => $item->ulid,
            'label' => $this->summary($type, $item),
            'organization' => $org && $org->isPublic() ? [
                'name' => $org->official_name,
                'domains' => $type === ClaimType::Affiliation ? array_slice($this->domains->accepted($org), 0, 5) : [],
                'has_representatives' => $org->representatives()->whereIn('role', ['owner', 'admin'])->where('user_id', '!=', $item->user_id)->exists(),
            ] : null,
        ];
    }
}
