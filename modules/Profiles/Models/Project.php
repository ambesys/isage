<?php

namespace Modules\Profiles\Models;

class Project extends ProfileItem
{
    protected $table = 'profile_projects';

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'is_current' => 'boolean'];
    }
}
