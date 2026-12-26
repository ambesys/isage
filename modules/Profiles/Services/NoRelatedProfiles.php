<?php

namespace Modules\Profiles\Services;

use Modules\Identity\Models\User;
use Modules\Profiles\Contracts\RelatedProfiles;
use Modules\Profiles\Models\IndividualProfile;

class NoRelatedProfiles implements RelatedProfiles
{
    public function for(IndividualProfile $profile, ?User $viewer): array
    {
        return [];
    }
}
