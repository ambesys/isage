<?php

namespace Modules\Integrations\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * A reference to a person or organization in another registry (PRD 6.5).
 * `imported` means the page itself was made from the registry's record. It
 * says nothing about who controls the page, so it never shows a verified mark.
 *
 * @property int $id
 * @property string $ulid
 * @property int|null $user_id
 * @property int|null $organization_id
 * @property string $type
 * @property string $value
 * @property string $status
 * @property string|null $exclusive_key
 * @property string|null $review_note
 * @property Carbon $created_at
 */
class LinkedIdentifier extends Model
{
    use HasPublicUlid;

    /**
     * self_reported   stated by the member or representative; no mark
     * imported        the page was made from the registry's record; no mark
     * staff_reviewed  staff checked that it belongs here
     * verified        proof of control (OAuth or a registry with a confirmed domain)
     * disputed        another holder has it; hidden until staff decide
     * rejected        staff declined it; hidden, only the workspace shows it
     */
    public const HIDDEN = ['disputed', 'rejected'];

    protected $fillable = ['user_id', 'organization_id', 'type', 'value', 'label', 'sort_order', 'status', 'visibility', 'source', 'verified_at', 'verified_by', 'exclusive_key', 'review_note'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $identifier): void {
            $identifier->setAttribute('value_hash', hash('sha256', $identifier->value));
        });
    }

    public static function exclusiveKey(string $type, string $value): string
    {
        return $type.':'.$value;
    }

    /** Who holds this identifier, or null when it is free. */
    public static function holderOf(string $type, string $value): ?self
    {
        return self::query()->where('exclusive_key', self::exclusiveKey($type, $value))->first();
    }

    /**
     * Organization identifiers that staff must look at: only types with one holder.
     *
     * @param  Builder<LinkedIdentifier>  $query
     */
    public function scopeForReview(Builder $query): void
    {
        $query->whereNotNull('organization_id')->whereIn('type', IdentifierTypes::organization()->exclusive())->whereIn('status', ['self_reported', 'disputed']);
    }
}
