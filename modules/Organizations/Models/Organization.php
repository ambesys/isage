<?php

namespace Modules\Organizations\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Organizations\Enums\OrganizationStatus;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Ror\RorFields;
use Modules\Platform\Models\Media;
use Modules\Shared\Concerns\HasPublicUlid;
use Symfony\Component\Intl\Countries;

/**
 * @property int $id
 * @property string $ulid
 * @property string $slug
 * @property string $official_name
 * @property string|null $short_name
 * @property string|null $description
 * @property string $country_code
 * @property string|null $city
 * @property string|null $website_url
 * @property OrganizationStatus $status
 * @property string $verification_status
 * @property string $created_via
 * @property int|null $parent_organization_id
 * @property int|null $merged_into_id
 * @property Carbon|null $verified_at
 * @property array<string, string|null>|null $ror_values
 * @property OrganizationType $type
 */
class Organization extends Model
{
    use HasPublicUlid, SoftDeletes;

    protected $fillable = [
        'slug', 'official_name', 'short_name', 'organization_type_id', 'parent_organization_id', 'description',
        'country_code', 'region', 'city', 'website_url', 'public_email', 'address', 'established_year',
        'logo_media_id', 'status', 'verification_status', 'created_via', 'created_by', 'is_demo', 'ror_values',
    ];

    // For staff only (Admin → Organizations → ROR updates).
    protected $hidden = ['ror_values'];

    protected function casts(): array
    {
        return [
            'status' => OrganizationStatus::class,
            'verified_at' => 'datetime',
            'established_year' => 'integer',
            'is_demo' => 'boolean',
            'ror_values' => 'array',
        ];
    }

    /** @return BelongsTo<OrganizationType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(OrganizationType::class, 'organization_type_id');
    }

    /** @return BelongsTo<Organization, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_organization_id');
    }

    /** @return BelongsTo<Media, $this> */
    public function logo(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'logo_media_id');
    }

    /** @return HasMany<OrganizationMember, $this> */
    public function representatives(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }

    /** @return HasMany<OrganizationDepartment, $this> */
    public function departments(): HasMany
    {
        return $this->hasMany(OrganizationDepartment::class)->orderBy('name');
    }

    /** @return HasMany<OrganizationClaim, $this> */
    public function claims(): HasMany
    {
        return $this->hasMany(OrganizationClaim::class);
    }

    /**
     * Everything except profiles imported from ROR that nobody has claimed (D6).
     *
     * @param  Builder<Organization>  $query
     * @return Builder<Organization>
     */
    public function scopeClaimed(Builder $query): Builder
    {
        return $query->where(fn (Builder $w) => $w->where('created_via', '!=', 'ror_import')
            ->orWhereHas('claims', fn (Builder $c) => $c->where('status', 'approved')));
    }

    public function isClaimed(): bool
    {
        return self::query()->withTrashed()->claimed()->whereKey($this->getKey())->exists();
    }

    /**
     * Pages that say something else than ROR, after someone chose to keep it that way.
     *
     * @param  Builder<Organization>  $query
     */
    public function scopeDiffersFromRor(Builder $query): void
    {
        $query->whereNotNull('ror_values')
            ->whereDoesntHave('rorProposals', fn (Builder $q) => $q->where('status', 'pending')->where('kind', 'fields'))
            ->where(function (Builder $any): void {
                foreach (array_keys(RorFields::LABELS) as $field) {
                    $any->orWhere(fn (Builder $q) => $q->whereNotNull('ror_values->'.$field)
                        ->where(fn (Builder $w) => $w->whereNull($field)->orWhereColumn($field, '!=', 'ror_values->'.$field)));
                }
            });
    }

    /** @return HasMany<RorUpdateProposal, $this> */
    public function rorProposals(): HasMany
    {
        return $this->hasMany(RorUpdateProposal::class);
    }

    /** @return HasOne<LinkedIdentifier, $this> */
    public function rorId(): HasOne
    {
        return $this->hasOne(LinkedIdentifier::class)->where('type', 'ror')->whereNotNull('exclusive_key');
    }

    /** @return HasMany<LinkedIdentifier, $this> */
    public function identifiers(): HasMany
    {
        return $this->hasMany(LinkedIdentifier::class)->orderBy('id');
    }

    /** @return HasMany<OrganizationInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(OrganizationInvitation::class);
    }

    /** @return HasMany<OrganizationDomain, $this> */
    public function domains(): HasMany
    {
        return $this->hasMany(OrganizationDomain::class);
    }

    /** @param Builder<Organization> $query */
    public function scopePublic(Builder $query): void
    {
        $query->where('status', OrganizationStatus::Active);
    }

    public function isPublic(): bool
    {
        return $this->status === OrganizationStatus::Active;
    }

    /**
     * Not a registration that is waiting or was turned down.
     *
     * @param  Builder<Organization>  $query
     */
    public function scopeReviewed(Builder $query): void
    {
        $query->whereNotIn('status', [OrganizationStatus::Pending, OrganizationStatus::Rejected]);
    }

    /** A page without an owner can be claimed (PRD 11.4). */
    public function hasOwner(): bool
    {
        return $this->representatives()->where('role', OrgRole::Owner->value)->exists();
    }

    public function roleOf(?User $user): ?OrgRole
    {
        if (! $user) {
            return null;
        }

        $member = $this->representatives->firstWhere('user_id', $user->id);

        return $member ? OrgRole::from($member->role) : null;
    }

    public function countryName(): string
    {
        return Countries::exists($this->country_code) ? Countries::getName($this->country_code) : $this->country_code;
    }

    public function displayName(): string
    {
        return $this->official_name;
    }
}
