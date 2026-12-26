<?php

namespace Modules\Moderation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $case_id
 * @property string $statement
 * @property string $status
 * @property string|null $note
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 */
class ModerationAppeal extends Model
{
    protected $fillable = ['case_id', 'statement'];

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }
}
