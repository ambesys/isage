<?php

namespace Modules\Organizations\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * @property int $id
 * @property string $status
 * @property string $kind
 * @property string $claimant_position
 * @property string|null $claimant_work_email
 * @property string|null $statement
 * @property int|null $verification_request_id
 * @property Organization $organization
 * @property User $claimant
 */
class OrganizationClaim extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'organization_id', 'claimant_user_id', 'kind', 'claimant_position', 'claimant_work_email', 'statement',
        'status', 'decision_reason', 'decided_by', 'decided_at',
    ];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class)->withTrashed();
    }

    /** Public ID of the linked verification request (Phase 2); null before it is created. */
    public function verificationRequestUlid(): ?string
    {
        return $this->verification_request_id
            ? DB::table('verification_requests')->where('id', $this->verification_request_id)->value('ulid')
            : null;
    }

    /** @return BelongsTo<User, $this> */
    public function claimant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimant_user_id');
    }
}
