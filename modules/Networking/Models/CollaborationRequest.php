<?php

namespace Modules\Networking\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\SubjectArea;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Shared\Concerns\HasPublicUlid;
use Modules\Shared\Enums\Visibility;
use Symfony\Component\Intl\Countries;

/**
 * A member's post about work they want to do with others.
 *
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property string $type
 * @property string $title
 * @property string $description
 * @property string|null $expertise
 * @property string $mode
 * @property string|null $country_code
 * @property Carbon|null $deadline
 * @property Visibility $visibility
 * @property string $status
 * @property string|null $staff_note
 * @property Carbon $adult_confirmed_at
 * @property Carbon|null $published_at
 * @property Carbon|null $expires_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User $author
 * @property-read IndividualProfile|null $profile
 */
class CollaborationRequest extends Model
{
    use HasPublicUlid;

    /** @var array<string, string> */
    public const TYPES = [
        'co_author' => 'Co-author',
        'research' => 'Research collaboration',
        'methods' => 'Help with research methods',
        'grant' => 'Joint grant application',
        'supervision' => 'Academic supervision',
        'conference' => 'Conference collaboration',
        'group' => 'Forming a research group',
        'interdisciplinary' => 'Interdisciplinary project',
    ];

    /** @var array<string, string> */
    public const MODES = ['remote' => 'Remote', 'in_person' => 'In person', 'hybrid' => 'Partly remote'];

    protected $fillable = ['type', 'title', 'description', 'expertise', 'mode', 'country_code', 'deadline', 'visibility'];

    protected function casts(): array
    {
        return ['visibility' => Visibility::class, 'deadline' => 'date', 'adult_confirmed_at' => 'datetime', 'published_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasOne<IndividualProfile, $this> */
    public function profile(): HasOne
    {
        return $this->hasOne(IndividualProfile::class, 'user_id', 'user_id');
    }

    /** @return BelongsToMany<SubjectArea, $this> */
    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(SubjectArea::class, 'collaboration_request_subjects')->orderByPivot('sort_order');
    }

    /** @return HasMany<CollaborationReply, $this> without the withdrawn ones */
    public function replies(): HasMany
    {
        return $this->hasMany(CollaborationReply::class)->where('status', '!=', 'withdrawn');
    }

    /** @param Builder<$this> $query */
    public function scopeRunning(Builder $query): void
    {
        $query->where('status', 'open')->where('expires_at', '>', now());
    }

    public function isRunning(): bool
    {
        return $this->status === 'open' && $this->expires_at?->isFuture() === true;
    }

    /** What the author sees. */
    public function state(): string
    {
        return $this->status === 'open' && ! $this->isRunning() ? 'ended' : $this->status;
    }

    public function place(): string
    {
        $country = $this->country_code && Countries::exists($this->country_code) ? Countries::getName($this->country_code) : null;

        return implode(' · ', array_filter([self::MODES[$this->mode] ?? null, $country]));
    }

    /** Changes with the text, so staff never decide about something they did not read. */
    public function fingerprint(): string
    {
        return hash('sha256', json_encode([$this->type, $this->title, $this->description, $this->expertise], JSON_THROW_ON_ERROR));
    }

    public function url(): string
    {
        return route('collaborations.show', $this->ulid);
    }
}
