<?php

namespace Modules\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * An old address that staff sent to a page of ours. It works only while the
 * old address has no page of its own.
 *
 * @property int $id
 * @property string $ulid
 * @property string $from_path
 * @property string $to_path
 * @property int $hits
 * @property int|null $created_by
 * @property Carbon|null $created_at
 */
class Redirect extends Model
{
    use HasPublicUlid;

    protected $fillable = ['from_path', 'to_path', 'created_by'];
}
