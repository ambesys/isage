<?php

namespace Modules\Profiles\Models;

class SupervisedThesis extends ProfileItem
{
    protected $table = 'profile_supervised_theses';

    protected function casts(): array
    {
        return ['is_current' => 'boolean'];
    }
}
