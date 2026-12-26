<?php

namespace Modules\Organizations\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * An e-mail domain that staff checked, or should check, for an institution.
 * It confirms work e-mail only and gives nobody control of the page.
 *
 * @property int $id
 * @property string $ulid
 * @property int $organization_id
 * @property string $domain
 * @property string $status pending | approved | declined
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 * @property Organization $organization
 */
class AffiliationDomain extends Model
{
    use HasPublicUlid;

    protected $table = 'organization_affiliation_domains';

    protected $fillable = ['organization_id', 'domain', 'status', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Members waiting for the answer. Emptied once they have it.
     *
     * @return BelongsToMany<User, $this>
     */
    public function requesters(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'affiliation_domain_requests');
    }
}
