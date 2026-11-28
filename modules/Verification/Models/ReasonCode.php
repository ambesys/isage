<?php

namespace Modules\Verification\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $applies_to
 * @property string $label
 * @property string|null $member_message
 * @property bool $is_active
 */
class ReasonCode extends Model
{
    protected $table = 'verification_reason_codes';

    protected $fillable = ['code', 'applies_to', 'label', 'member_message', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
