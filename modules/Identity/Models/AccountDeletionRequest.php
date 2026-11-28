<?php

namespace Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property string|null $reason
 * @property string $status
 * @property Carbon $scheduled_for
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $completed_at
 */
class AccountDeletionRequest extends Model
{
    use HasPublicUlid;

    protected $fillable = ['user_id', 'reason', 'status', 'scheduled_for', 'cancelled_at', 'completed_at'];

    protected function casts(): array
    {
        return ['reason' => 'encrypted', 'scheduled_for' => 'datetime', 'cancelled_at' => 'datetime', 'completed_at' => 'datetime'];
    }
}
