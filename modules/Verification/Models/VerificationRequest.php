<?php

namespace Modules\Verification\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Modules\Organizations\Models\Organization;
use Modules\Shared\Concerns\HasPublicUlid;
use Modules\Verification\Enums\RequestStatus;

/**
 * @property int $id
 * @property string $ulid
 * @property int $requester_user_id
 * @property string $subject_type
 * @property int $subject_id
 * @property string $kind
 * @property RequestStatus $status
 * @property string|null $statement
 * @property Carbon|null $submitted_at
 * @property int|null $assigned_reviewer_id
 * @property Carbon|null $sla_due_at
 * @property Carbon|null $more_info_requested_at
 * @property Carbon $created_at
 * @property User $requester
 * @property User|null $reviewer
 */
class VerificationRequest extends Model
{
    use HasPublicUlid;

    protected $fillable = ['requester_user_id', 'subject_type', 'subject_id', 'kind', 'status', 'statement', 'submitted_at', 'assigned_reviewer_id', 'sla_due_at', 'more_info_requested_at'];

    protected function casts(): array
    {
        return [
            'status' => RequestStatus::class,
            'submitted_at' => 'datetime',
            'sla_due_at' => 'datetime',
            'more_info_requested_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_user_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_reviewer_id');
    }

    /** @return HasMany<VerificationClaim, $this> */
    public function claims(): HasMany
    {
        return $this->hasMany(VerificationClaim::class);
    }

    /** Values of the column "kind" and what staff read. */
    public const KINDS = [
        'affiliation' => 'Affiliation',
        'credential' => 'Position, degree or certification',
        'authorship' => 'Author of a publication',
        'organization' => 'Organization',
        'identity_link' => 'ORCID iD',
        'journal' => 'Journal',
        'publisher' => 'Publisher',
    ];

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst($this->kind);
    }

    public function isOrganization(): bool
    {
        return $this->subject_type === 'organization';
    }

    public function subjectOrganization(): ?Organization
    {
        return $this->isOrganization() ? Organization::withTrashed()->find($this->subject_id) : null;
    }
}
