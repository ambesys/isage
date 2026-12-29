<?php

namespace Modules\Leads\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id the new member
 * @property int $invited_by
 */
class InvitedMember extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'invited_by'];
}
