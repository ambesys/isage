<?php

namespace Modules\Leads\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;

/**
 * Someone we may invite. Not a member: a lead has no account, profile or public page.
 *
 * @property int $id
 * @property string $ulid
 * @property string $email
 * @property string|null $name
 * @property string|null $affiliation
 * @property string|null $country_code
 * @property string $status
 * @property string|null $domain_check
 * @property Carbon|null $joined_at
 * @property int $invites_sent
 * @property Carbon|null $last_invited_at
 * @property Carbon|null $invite_queued_at
 * @property Carbon|null $invite_failed_at
 * @property int|null $user_id
 * @property Carbon $created_at
 * @property-read LeadImport|null $import
 * @property-read User|null $addedBy
 * @property-read User|null $referrer
 */
class Lead extends Model
{
    use HasUlids;

    protected $fillable = ['email', 'email_domain', 'name', 'affiliation', 'country_code', 'lead_import_id', 'added_by', 'referrer_id'];

    protected function casts(): array
    {
        return ['joined_at' => 'datetime', 'domain_checked_at' => 'datetime', 'last_invited_at' => 'datetime', 'invite_queued_at' => 'datetime', 'invite_failed_at' => 'datetime'];
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    /** @return BelongsTo<LeadImport, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(LeadImport::class, 'lead_import_id');
    }

    /** @return BelongsTo<User, $this> */
    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    /** @return BelongsTo<User, $this> */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_id');
    }
}
