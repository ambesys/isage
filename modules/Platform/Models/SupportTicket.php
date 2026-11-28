<?php

namespace Modules\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Concerns\HasPublicUlid;

class SupportTicket extends Model
{
    use HasPublicUlid;

    public const CATEGORIES = [
        'general' => 'General question',
        'membership' => 'Membership or certificate',
        'verification' => 'Verification',
        'organization' => 'Organization profile',
        'privacy' => 'Privacy or data request',
        'report' => 'Report a problem or impersonation',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['email' => 'encrypted'];
    }
}
