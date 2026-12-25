<?php

namespace Modules\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Enums\PublicIdKind;

/**
 * Append-only register of every public ID ever issued.
 *
 * @property int $id
 * @property string $value
 * @property PublicIdKind $kind
 * @property int $format_version
 */
class PublicIdReservation extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'public_ids';

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }

    protected function casts(): array
    {
        return ['kind' => PublicIdKind::class, 'format_version' => 'integer'];
    }
}
