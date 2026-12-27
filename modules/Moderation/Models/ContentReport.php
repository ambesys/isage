<?php

namespace Modules\Moderation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;

/**
 * @property int $id
 * @property int $case_id
 * @property int|null $reporter_id
 * @property string $reason
 * @property string $details
 * @property array{name: string, headline: string|null, about: string|null, post?: array{kind: string, title: string, text: string}} $snapshot
 * @property Carbon $created_at
 * @property-read User|null $reporter
 */
class ContentReport extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['case_id', 'reporter_id', 'reason', 'details', 'snapshot'];

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }
}
