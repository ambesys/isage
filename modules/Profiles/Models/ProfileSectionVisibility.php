<?php

namespace Modules\Profiles\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $profile_id
 * @property string $section
 * @property string $visibility
 */
class ProfileSectionVisibility extends Model
{
    protected $table = 'profile_section_visibility';

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $fillable = ['profile_id', 'section', 'visibility'];
}
