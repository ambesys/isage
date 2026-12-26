<?php

namespace Modules\Profiles\Listeners;

use Modules\Organizations\Events\OrganizationsMerged;
use Modules\Profiles\Models\AcademicQualification;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Models\ProfessionalExperience;

class MoveProfileItemsToMergedOrganization
{
    public function handle(OrganizationsMerged $event): void
    {
        [$from, $to] = [$event->duplicate->id, $event->kept->id];

        $event->moved['affiliations'] = OrganizationAffiliation::query()->where('organization_id', $from)->update(['organization_id' => $to]);
        $event->moved['experience'] = ProfessionalExperience::query()->where('organization_id', $from)->update(['organization_id' => $to]);
        $event->moved['qualifications'] = AcademicQualification::query()->where('institution_id', $from)->update(['institution_id' => $to]);
    }
}
