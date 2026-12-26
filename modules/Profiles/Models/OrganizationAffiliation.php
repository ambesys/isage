<?php

namespace Modules\Profiles\Models;

/**
 * @property int|null $organization_id
 * @property string|null $organization_name_text
 * @property string|null $position_title
 * @property bool $is_current
 */
class OrganizationAffiliation extends ProfileItem
{
    protected $table = 'organization_affiliations';

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'is_current' => 'boolean'];
    }
}
