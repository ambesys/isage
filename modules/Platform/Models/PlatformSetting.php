<?php

namespace Modules\Platform\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One platform-wide setting value. Definitions (type, default, visibility)
 * live in config/platform.php; this table stores the administrator's values.
 *
 * @property string $key
 * @property string $group
 * @property string $type
 * @property string|null $value
 * @property bool $is_public
 * @property int|null $updated_by
 */
class PlatformSetting extends Model
{
    protected $fillable = ['key', 'group', 'type', 'value', 'is_public', 'updated_by'];

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
        ];
    }
}
