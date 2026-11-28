<?php

namespace Modules\Profiles\Models;

class ProfessionalCertification extends ProfileItem
{
    protected $table = 'professional_certifications';

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'expires_on' => 'date'];
    }
}
