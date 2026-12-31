<?php

namespace Modules\Membership\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Only a hash of the key is stored. The journal sees the key once.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $key_hash
 * @property Carbon|null $last_used_at
 */
class PartnerKey extends Model
{
    protected $fillable = ['organization_id', 'key_hash', 'last_used_at'];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }
}
