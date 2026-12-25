<?php

namespace Modules\Profiles\Models;

class ProfessionalExperience extends ProfileItem
{
    protected $table = 'professional_experiences';

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'is_current' => 'boolean'];
    }
}
