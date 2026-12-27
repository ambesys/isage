<?php

namespace Modules\Notifications\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $type
 * @property string $subject
 * @property string $body
 * @property Carbon|null $updated_at
 */
class EmailTemplate extends Model
{
    protected $fillable = ['type', 'subject', 'body', 'updated_by'];
}
