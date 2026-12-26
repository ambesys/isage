<?php

namespace Modules\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * @property int $id
 * @property string $ulid
 * @property string $path
 * @property int $from_own_pages
 * @property int $from_other_sites
 * @property int $from_search_engines
 * @property string|null $linked_on
 * @property Carbon $last_seen_at
 */
class MissingPage extends Model
{
    use HasPublicUlid;

    public $timestamps = false;

    protected $fillable = ['path'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }
}
