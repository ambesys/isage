<?php

namespace Modules\Notifications\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $user_id
 * @property string $type
 * @property bool $mail
 * @property bool $in_app
 */
class NotificationPreference extends Model
{
    protected $fillable = ['user_id', 'type', 'mail', 'in_app'];

    protected function casts(): array
    {
        return ['mail' => 'boolean', 'in_app' => 'boolean'];
    }
}
