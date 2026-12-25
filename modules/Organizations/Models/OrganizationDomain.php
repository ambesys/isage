<?php

namespace Modules\Organizations\Models;

use Illuminate\Database\Eloquent\Model;

class OrganizationDomain extends Model
{
    protected $fillable = ['organization_id', 'domain', 'verification_method', 'verified_at', 'is_primary'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime', 'is_primary' => 'boolean'];
    }
}
