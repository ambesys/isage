<?php

namespace Modules\Profiles\Models;

class OrganizationAffiliation extends ProfileItem
{
    protected $table = 'organization_affiliations';

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'is_current' => 'boolean'];
    }
}
