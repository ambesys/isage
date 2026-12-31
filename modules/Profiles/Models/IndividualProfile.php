<?php

namespace Modules\Profiles\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Modules\Platform\Models\Media;
use Modules\Profiles\Support\ProfileSections;
use Modules\Shared\Concerns\HasPublicUlid;
use Modules\Shared\Enums\Visibility;
use Symfony\Component\Intl\Countries;

/**
 * @property int $id
 * @property int $user_id
 * @property string $ulid
 * @property string $username
 * @property string|null $title
 * @property string $given_name
 * @property string|null $family_name
 * @property string $display_name
 * @property string|null $headline
 * @property string|null $bio
 * @property string|null $country_code
 * @property string|null $city
 * @property string|null $primary_language
 * @property Visibility $visibility
 * @property int $completeness_score
 * @property bool $setup_pending
 * @property Carbon|null $hidden_at
 * @property User $user
 * @property Media|null $photo
 */
class IndividualProfile extends Model
{
    use HasPublicUlid, SoftDeletes;

    protected $fillable = [
        'user_id', 'username', 'title', 'given_name', 'family_name', 'display_name', 'headline', 'bio', 'photo_media_id',
        'country_code', 'city', 'primary_language', 'visibility', 'completeness_score', 'is_demo', 'setup_pending',
    ];

    protected function casts(): array
    {
        return ['visibility' => Visibility::class, 'is_demo' => 'boolean', 'hidden_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        // Includes soft-deleted accounts so callers can check trashed() explicitly.
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return BelongsTo<Media, $this> */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'photo_media_id');
    }

    /** @return HasMany<ProfileSectionVisibility, $this> */
    public function sectionVisibility(): HasMany
    {
        return $this->hasMany(ProfileSectionVisibility::class, 'profile_id');
    }

    public function visibilityFor(string $section): Visibility
    {
        $row = $this->sectionVisibility->firstWhere('section', $section);

        return $row ? Visibility::from($row->visibility) : ProfileSections::defaultVisibility($section);
    }

    /** For pages about this person. The title is the member's own word, so nothing official shows it. */
    public function titledName(): string
    {
        return trim($this->title.' '.$this->display_name);
    }

    public function countryName(): ?string
    {
        return $this->country_code && Countries::exists($this->country_code) ? Countries::getName($this->country_code) : null;
    }

    public function publicUrl(): string
    {
        return route('profiles.show', $this->username);
    }
}
