<?php

namespace Modules\Integrations\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Integrations\Enums\RorImportStatus;

/**
 * One run of the ROR sync.
 *
 * @property int $id
 * @property string|null $version
 * @property string|null $schema_version
 * @property string|null $checksum
 * @property RorImportStatus $status
 * @property array<string, int>|null $counts
 * @property string|null $error
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 */
class RorImport extends Model
{
    public $timestamps = false;

    protected $fillable = ['version', 'schema_version', 'checksum', 'status', 'counts', 'error', 'started_at', 'finished_at'];

    protected function casts(): array
    {
        return ['status' => RorImportStatus::class, 'counts' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /** The run whose data is live now, or null before the first import. */
    public static function current(): ?self
    {
        return self::query()->where('status', RorImportStatus::Imported)->latest('id')->first();
    }
}
