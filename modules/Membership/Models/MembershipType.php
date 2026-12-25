<?php

namespace Modules\Membership\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Membership\Enums\HolderType;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property HolderType $holder_type
 * @property string|null $role_group
 * @property bool $is_active
 */
class MembershipType extends Model
{
    protected $fillable = ['code', 'name', 'holder_type', 'role_group', 'description', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['holder_type' => HolderType::class, 'is_active' => 'boolean'];
    }
}
