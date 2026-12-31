<?php

namespace Modules\Organizations\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * A journal's or publisher's discount on publication fees. The text never changes after it was
 * sent: a new version is a new row, so staff approve exactly what they read.
 *
 * @property int $id
 * @property string $ulid
 * @property int $organization_id
 * @property int $discount_percent
 * @property string $applies_to
 * @property string|null $conditions
 * @property Carbon $ends_on
 * @property string $status submitted | approved | declined | withdrawn | ended
 * @property bool|null $is_connected
 * @property int|null $submitted_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_reason
 * @property Carbon $created_at
 * @property Organization $organization
 */
class PartnerOffer extends Model
{
    use HasPublicUlid;

    protected $fillable = ['organization_id', 'discount_percent', 'applies_to', 'conditions', 'ends_on', 'status', 'is_connected', 'submitted_by', 'decided_by', 'decided_at', 'decision_reason'];

    protected function casts(): array
    {
        return ['ends_on' => 'date', 'decided_at' => 'datetime', 'is_connected' => 'boolean'];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Shown to the public: approved, not past its last day, and the organization's page is public.
     *
     * @param  Builder<PartnerOffer>  $query
     */
    public function scopeRunning(Builder $query): void
    {
        $query->where('status', 'approved')->whereDate('ends_on', '>=', today())
            ->whereHas('organization', fn (Builder $o) => $o->where('status', 'active'));
    }

    /** @param  Builder<PartnerOffer>  $query */
    public function scopeWaiting(Builder $query): void
    {
        $query->where('status', 'submitted')->whereHas('organization', fn (Builder $o) => $o->where('status', 'active'));
    }

    public function isOver(): bool
    {
        return $this->ends_on->lt(today());
    }
}
