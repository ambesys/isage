<?php

namespace Modules\Membership\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Modules\Membership\Enums\CertificateStatus;
use Modules\Membership\Enums\HolderType;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Organizations\Models\Organization;
use Modules\Shared\Concerns\HasPublicUlid;
use Modules\Shared\Support\PublicId;

/**
 * Never deleted: closed memberships keep their public ID reserved forever.
 *
 * @property int $id
 * @property string $ulid
 * @property HolderType $holder_type
 * @property int|null $user_id
 * @property int|null $organization_id
 * @property int $membership_type_id
 * @property string|null $public_id 12 (person) or 9 (organization) characters, no dashes
 * @property MembershipStatus $status
 * @property Carbon|null $activated_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $closed_at
 * @property string|null $display_name_snapshot
 * @property string|null $certificate_name_latin
 * @property bool $public_name_on_verify
 * @property bool $show_title a checked title stands before the name on the certificate and the card
 * @property int $linkedin_reminders
 * @property Carbon|null $linkedin_reminded_at
 * @property Carbon|null $linkedin_reminder_ended_at
 * @property int $post_reminders
 * @property Carbon|null $post_reminded_at
 * @property Carbon|null $post_reminder_ended_at
 * @property MembershipType $type
 * @property User|null $user
 * @property Organization|null $organization
 * @property Carbon $created_at
 */
class Membership extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'holder_type', 'user_id', 'organization_id', 'membership_type_id', 'status',
        'display_name_snapshot', 'certificate_name_latin', 'public_name_on_verify', 'show_title',
    ];

    protected function casts(): array
    {
        return [
            'holder_type' => HolderType::class,
            'status' => MembershipStatus::class,
            'activated_at' => 'datetime',
            'expires_at' => 'datetime',
            'closed_at' => 'datetime',
            'public_name_on_verify' => 'boolean',
            'show_title' => 'boolean',
            'linkedin_reminders' => 'integer',
            'linkedin_reminded_at' => 'datetime',
            'linkedin_reminder_ended_at' => 'datetime',
            'post_reminders' => 'integer',
            'post_reminded_at' => 'datetime',
            'post_reminder_ended_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<MembershipType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(MembershipType::class, 'membership_type_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class)->withTrashed();
    }

    /** @return HasMany<MembershipCertificate, $this> */
    public function certificates(): HasMany
    {
        return $this->hasMany(MembershipCertificate::class)->latest('id');
    }

    /** @return HasOne<MembershipCertificate, $this> */
    public function currentCertificate(): HasOne
    {
        return $this->hasOne(MembershipCertificate::class)->where('status', CertificateStatus::Valid)->latestOfMany();
    }

    /** @return HasMany<MembershipStatusHistory, $this> */
    public function history(): HasMany
    {
        return $this->hasMany(MembershipStatusHistory::class)->latest('id');
    }

    public function isIndividual(): bool
    {
        return $this->holder_type === HolderType::Individual;
    }

    /** The public ID with dashes, for screens, e-mails and print. */
    public function displayId(): ?string
    {
        return $this->public_id === null ? null : PublicId::display($this->public_id);
    }

    /** The holder's current name (live, not the snapshot). */
    public function holderName(): string
    {
        if ($this->isIndividual()) {
            return $this->user_id !== null ? $this->user->name : (string) $this->display_name_snapshot;
        }

        return $this->organization_id !== null ? $this->organization->official_name : (string) $this->display_name_snapshot;
    }
}
