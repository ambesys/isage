<?php

namespace Modules\Membership\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * @property int $id
 * @property string $ulid
 * @property int $supporter_id
 * @property string $plan year | life
 * @property string $reference
 * @property string $status reported | confirmed | declined | ended
 * @property Carbon|null $starts_on
 * @property Carbon|null $ends_on
 * @property Carbon|null $decided_at
 * @property string|null $reason
 * @property Carbon $created_at
 * @property Supporter $supporter
 */
class SupporterPayment extends Model
{
    use HasPublicUlid;

    public const PLANS = ['year' => 'One year', 'life' => 'Life'];

    protected $fillable = ['plan', 'reference', 'status', 'starts_on', 'ends_on', 'decided_by', 'decided_at', 'reason'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Supporter, $this> */
    public function supporter(): BelongsTo
    {
        return $this->belongsTo(Supporter::class);
    }

    /** @param  Builder<SupporterPayment>  $query */
    public function scopeRunning(Builder $query): void
    {
        $query->where('status', 'confirmed')->whereDate('starts_on', '<=', today())
            ->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()));
    }
}
