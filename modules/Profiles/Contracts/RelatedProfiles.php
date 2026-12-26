<?php

namespace Modules\Profiles\Contracts;

use Modules\Identity\Models\User;
use Modules\Profiles\Models\IndividualProfile;

/** Other members to show next to a profile, each with the reason. Bound by the Search module; Profiles ships an empty default. */
interface RelatedProfiles
{
    /** @return array<int, array{name: string, url: string, photo: string|null, initials: string, headline: string|null, reason: string}> */
    public function for(IndividualProfile $profile, ?User $viewer): array;
}
