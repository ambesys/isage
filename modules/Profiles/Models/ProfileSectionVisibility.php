<?php

namespace Modules\Profiles\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Enums\Visibility;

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

    /**
     * The only way to change a setting. The table's key has two columns, which
     * Eloquent cannot update: save() would change nothing and report success.
     */
    public static function set(int $profileId, string $section, Visibility $visibility): void
    {
        self::query()->upsert([['profile_id' => $profileId, 'section' => $section, 'visibility' => $visibility->value]], ['profile_id', 'section'], ['visibility']);
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Use ProfileSectionVisibility::set().'));
    }
}
