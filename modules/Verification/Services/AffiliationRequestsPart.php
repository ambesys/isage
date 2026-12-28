<?php

namespace Modules\Verification\Services;

use Modules\Identity\Models\User;
use Modules\Organizations\Contracts\WorkspacePart;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Models\Organization;
use Modules\Verification\Actions\RepresentativeConfirmation;

/** The tab "Affiliation requests" for owners and admins. */
class AffiliationRequestsPart implements WorkspacePart
{
    public function __construct(private readonly RepresentativeConfirmation $confirmation) {}

    public function key(): string
    {
        return 'affiliations';
    }

    public function tab(Organization $organization, User $user): ?array
    {
        return $this->allowed($organization, $user)
            ? ['label' => 'Affiliation requests', 'path' => 'affiliations', 'waiting' => $this->confirmation->pending($organization)->count()] : null;
    }

    public function data(Organization $organization, User $user): ?array
    {
        if (! $this->allowed($organization, $user)) {
            return null;
        }
        $pending = $this->confirmation->pending($organization);

        return ['waiting' => $pending->count(), 'oldest' => $pending->first()?->created_at->toFormattedDateString()];
    }

    private function allowed(Organization $organization, User $user): bool
    {
        return $user->isActive() && ($organization->roleOf($user)?->atLeast(OrgRole::Admin) ?? false);
    }
}
