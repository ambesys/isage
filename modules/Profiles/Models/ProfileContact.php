<?php

namespace Modules\Profiles\Models;

class ProfileContact extends ProfileItem
{
    protected $table = 'profile_contacts';

    protected function casts(): array
    {
        return ['value' => 'encrypted'];
    }
}
