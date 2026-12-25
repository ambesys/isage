<?php

namespace Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property bool $indexing_opt_in
 * @property bool $show_in_directories
 * @property string $messaging_policy
 */
class UserPreference extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = ['user_id', 'indexing_opt_in', 'show_in_directories', 'messaging_policy'];

    protected $attributes = ['indexing_opt_in' => false, 'show_in_directories' => true, 'messaging_policy' => 'connections'];

    protected function casts(): array
    {
        return ['indexing_opt_in' => 'boolean', 'show_in_directories' => 'boolean'];
    }
}
