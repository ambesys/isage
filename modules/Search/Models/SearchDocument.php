<?php

namespace Modules\Search\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $entity_type
 * @property int $entity_id
 * @property string $audience
 * @property string|null $kind
 * @property string|null $country_code
 * @property int|null $year
 * @property string $title
 * @property string $body
 * @property Carbon $indexed_at
 */
class SearchDocument extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['indexed_at' => 'datetime'];
    }
}
