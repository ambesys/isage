<?php

namespace Modules\Verification\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $claim_id
 * @property string $domain
 * @property string $code_hash
 * @property int $attempts
 * @property Carbon $expires_at
 * @property Carbon|null $confirmed_at
 */
class EmailCode extends Model
{
    protected $table = 'verification_email_codes';

    protected $fillable = ['user_id', 'claim_id', 'domain', 'code_hash', 'attempts', 'expires_at', 'confirmed_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'confirmed_at' => 'datetime', 'attempts' => 'integer'];
    }
}
