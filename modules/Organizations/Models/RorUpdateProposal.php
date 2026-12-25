<?php

namespace Modules\Organizations\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * A change in ROR that a person must decide on.
 *
 * - fields: {field: {from, to}} — ROR has new values
 * - moved: {from, to} — already moved to the successor; staff check it
 * - successor: {from, candidates} — staff choose the successor
 * - retired: {from} — ROR retired the record and names no usable successor
 *
 * @property int $id
 * @property string $ulid
 * @property int $organization_id
 * @property string $audience
 * @property string $kind
 * @property array<string, mixed> $changes
 * @property string $status
 * @property Carbon|null $decided_at
 * @property Carbon|null $asked_at
 * @property Carbon|null $reminded_at
 * @property Carbon|null $escalated_at
 * @property Organization $organization
 */
class RorUpdateProposal extends Model
{
    use HasPublicUlid;

    protected $fillable = ['organization_id', 'audience', 'kind', 'changes', 'changes_hash', 'status', 'decided_by', 'decided_at', 'asked_at', 'reminded_at', 'escalated_at'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'decided_at' => 'datetime', 'asked_at' => 'datetime', 'reminded_at' => 'datetime', 'escalated_at' => 'datetime'];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @param Builder<RorUpdateProposal> $query */
    public function scopePending(Builder $query): void
    {
        $query->where('status', 'pending');
    }

    /**
     * What staff may decide on: their own items, and what representatives left open too long.
     *
     * @param  Builder<RorUpdateProposal>  $query
     */
    public function scopeForStaff(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->where('audience', 'staff')->orWhereNotNull('escalated_at'));
    }

    public function isForStaff(): bool
    {
        return $this->audience === 'staff' || $this->escalated_at !== null;
    }
}
