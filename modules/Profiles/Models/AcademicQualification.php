<?php

namespace Modules\Profiles\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Organizations\Models\Organization;

class AcademicQualification extends ProfileItem
{
    protected $table = 'academic_qualifications';

    /** @return BelongsTo<Organization, $this> */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'institution_id');
    }
}
