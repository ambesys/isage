<?php

namespace Modules\Verification\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Modules\Shared\Concerns\HasPublicUlid;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Enums\ClaimType;

/**
 * @property int $id
 * @property string $ulid
 * @property int $verification_request_id
 * @property ClaimType $claim_type
 * @property string|null $claimable_type
 * @property int|null $claimable_id
 * @property string $claim_summary
 * @property ClaimStatus $status
 * @property string $level
 * @property string $method
 * @property string|null $scope_note
 * @property Carbon|null $decided_at
 * @property Carbon|null $approved_at
 * @property Carbon|null $review_due_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $expiry_warned_at
 * @property Carbon|null $revoked_at
 * @property Carbon $created_at
 * @property VerificationRequest $request
 * @property Model|null $claimable
 */
class VerificationClaim extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'verification_request_id', 'claim_type', 'claimable_type', 'claimable_id', 'claim_summary', 'status', 'level', 'method',
        'scope_note', 'decided_at', 'approved_at', 'review_due_at', 'expires_at', 'expiry_warned_at', 'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'claim_type' => ClaimType::class,
            'status' => ClaimStatus::class,
            'decided_at' => 'datetime',
            'approved_at' => 'datetime',
            'review_due_at' => 'datetime',
            'expires_at' => 'datetime',
            'expiry_warned_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<VerificationRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(VerificationRequest::class, 'verification_request_id');
    }

    /** @return MorphTo<Model, $this> */
    public function claimable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return HasMany<VerificationEvidence, $this> */
    public function evidence(): HasMany
    {
        return $this->hasMany(VerificationEvidence::class, 'claim_id');
    }

    /** @return HasMany<VerificationReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(VerificationReview::class, 'claim_id')->latest('id');
    }

    /** @return HasMany<VerificationEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(VerificationEvent::class, 'claim_id')->orderBy('id');
    }

    /** @param Builder<VerificationClaim> $query */
    public function scopeApprovedNow(Builder $query): void
    {
        $query->where('status', ClaimStatus::Approved)->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** Text of the badge for this claim. A work e-mail names the confirmed domain, never a role. */
    public function badge(): string
    {
        $domain = $this->claim_type === ClaimType::EmailDomain
            ? $this->events->last(fn (VerificationEvent $e) => $e->event === 'work_email_confirmed')?->meta['domain'] ?? null
            : null;

        return $this->claim_type->badge($this->method, (string) $this->approved_at?->format('M Y'), $domain);
    }

    /** The representative's latest answer, if the member asked the organization. */
    public function organizationDecision(): ?VerificationEvent
    {
        return $this->events->last(fn (VerificationEvent $e) => in_array($e->event, ['organization_confirmed', 'organization_declined'], true));
    }

    public function isDisputed(): bool
    {
        return $this->events->contains('event', 'disputed');
    }

    public function isCurrentlyApproved(): bool
    {
        return $this->status === ClaimStatus::Approved && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
