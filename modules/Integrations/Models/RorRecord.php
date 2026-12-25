<?php

namespace Modules\Integrations\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An institution in the local copy of ROR. Read-only: only the sync writes it.
 *
 * @property string $ror_id
 * @property string $status
 * @property string $name
 * @property string $names_search
 * @property array<int, string> $types
 * @property string|null $country_code
 * @property string|null $city
 * @property array<int, string> $domains
 * @property array<int, array{type: string, value: string}> $links
 * @property array<int, array{type: string, id: string, label: string}> $relationships
 * @property string $record_hash
 * @property int $relation_count
 */
class RorRecord extends Model
{
    protected $table = 'ror_records';

    protected $primaryKey = 'ror_id';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['types' => 'array', 'domains' => 'array', 'links' => 'array', 'relationships' => 'array'];
    }

    protected static function booted(): void
    {
        static::saving(fn () => false);
        static::deleting(fn () => false);
    }
}
