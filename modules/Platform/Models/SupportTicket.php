<?php

namespace Modules\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * @property string $name
 * @property string $email
 * @property string $category
 * @property string $subject
 * @property string $body
 * @property string $status
 * @property int|null $user_id
 * @property Carbon $created_at
 * @property Carbon|null $closed_at
 * @property int|null $closed_by
 */
class SupportTicket extends Model
{
    use HasPublicUlid;

    public const CATEGORIES = [
        'general' => 'General question',
        'membership' => 'Membership or certificate',
        'verification' => 'Verification',
        'organization' => 'Organization profile',
        'privacy' => 'Privacy or data request',
        'copyright' => 'Copyright or takedown notice',
        'feedback' => 'Feedback about the site',
        'help' => 'Suggestion or offer to help',
        'report' => 'Report a problem or impersonation',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['email' => 'encrypted', 'closed_at' => 'datetime'];
    }
}
