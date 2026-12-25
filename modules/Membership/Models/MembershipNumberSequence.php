<?php

namespace Modules\Membership\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $scope_key
 * @property int $last_value
 */
class MembershipNumberSequence extends Model
{
    protected $fillable = ['scope_key', 'last_value'];

    protected function casts(): array
    {
        return ['last_value' => 'integer'];
    }
}
