<?php

namespace Modules\Membership\Services;

use Modules\Identity\Models\User;
use Modules\Organizations\Contracts\WorkspacePart;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\PartnerOffer;

/** The tab "Discount codes" in a partner's workspace. */
class PartnerKeyPart implements WorkspacePart
{
    public static function allows(Organization $organization, User $user): bool
    {
        return $user->can('manageRepresentatives', $organization) // owners and admins
            && PartnerOffer::query()->running()->where('organization_id', $organization->id)->exists();
    }

    public function key(): string
    {
        return 'partner_codes';
    }

    public function tab(Organization $organization, User $user): ?array
    {
        return self::allows($organization, $user) ? ['label' => 'Discount codes', 'path' => 'discount-codes', 'waiting' => 0] : null;
    }

    public function data(Organization $organization, User $user): ?array
    {
        return null;
    }
}
