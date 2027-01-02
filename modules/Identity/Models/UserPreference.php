<?php

namespace Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property bool $indexing_opt_in
 * @property bool $show_in_directories
 * @property bool $open_to_review
 * @property bool $open_to_expert_requests
 * @property bool $accepts_connection_requests
 * @property bool $thank_publicly we may name the member when we thank those who invited colleagues
 * @property string $messaging_policy
 */
class UserPreference extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = ['user_id', 'indexing_opt_in', 'show_in_directories', 'open_to_review', 'open_to_expert_requests', 'accepts_connection_requests', 'thank_publicly', 'messaging_policy'];

    protected $attributes = ['indexing_opt_in' => false, 'show_in_directories' => true, 'open_to_review' => false, 'open_to_expert_requests' => false, 'accepts_connection_requests' => true, 'thank_publicly' => false, 'messaging_policy' => 'connections'];

    protected function casts(): array
    {
        return ['indexing_opt_in' => 'boolean', 'show_in_directories' => 'boolean', 'open_to_review' => 'boolean', 'open_to_expert_requests' => 'boolean', 'accepts_connection_requests' => 'boolean', 'thank_publicly' => 'boolean'];
    }
}
