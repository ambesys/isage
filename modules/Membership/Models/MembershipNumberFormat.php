<?php

namespace Modules\Membership\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $prefix
 * @property string $pattern
 * @property string $sequence_scope
 * @property Carbon $effective_from
 * @property bool $is_current
 */
class MembershipNumberFormat extends Model
{
    public const DEFAULT_PATTERN = '{PREFIX}-{CODE}-{YYYY}-{SEQ:6}';

    protected $fillable = ['prefix', 'pattern', 'sequence_scope', 'effective_from', 'is_current', 'created_by'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'is_current' => 'boolean'];
    }
}
