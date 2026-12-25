<?php

namespace Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property string $status
 * @property string|null $file_path
 * @property int|null $size
 * @property Carbon|null $completed_at
 * @property Carbon|null $expires_at
 * @property Carbon $created_at
 */
class DataExportRequest extends Model
{
    use HasPublicUlid;

    protected $fillable = ['user_id', 'status', 'file_path', 'size', 'completed_at', 'expires_at'];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime', 'expires_at' => 'datetime', 'size' => 'integer'];
    }

    public function isDownloadable(): bool
    {
        return $this->status === 'ready' && $this->file_path !== null && $this->expires_at?->isFuture() === true;
    }
}
