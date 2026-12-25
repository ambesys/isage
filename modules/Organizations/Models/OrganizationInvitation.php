<?php

namespace Modules\Organizations\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * @property int $id
 * @property string $ulid
 * @property int $organization_id
 * @property string $email_enc
 * @property string $email_hash
 * @property string $role
 * @property int|null $invited_by
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $declined_at
 * @property Carbon|null $revoked_at
 * @property Organization $organization
 * @property User|null $inviter
 */
class OrganizationInvitation extends Model
{
    use HasPublicUlid;

    public const VALID_DAYS = 14;

    protected $fillable = ['organization_id', 'email_enc', 'email_hash', 'role', 'token_hash', 'invited_by', 'accepted_user_id', 'expires_at', 'accepted_at', 'declined_at', 'revoked_at'];

    protected $hidden = ['token_hash', 'email_enc', 'email_hash'];

    protected function casts(): array
    {
        return [
            'email_enc' => 'encrypted',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'declined_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public static function emailHash(string $email): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($email)), (string) config('app.key'));
    }

    public static function tokenHash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** @param Builder<OrganizationInvitation> $query */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('accepted_at')->whereNull('declined_at')->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    public function isPending(): bool
    {
        return $this->accepted_at === null && $this->declined_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
