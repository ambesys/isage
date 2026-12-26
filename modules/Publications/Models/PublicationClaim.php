<?php

namespace Modules\Publications\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * A member says which author of a publication they are.
 *
 * @property int $id
 * @property string $ulid
 * @property int $publication_id
 * @property int $publication_author_id
 * @property int $user_id
 * @property string $status
 * @property int|null $confirmed_author_id
 * @property string|null $note
 * @property Carbon $created_at
 * @property-read Publication $publication
 * @property-read PublicationAuthor $author
 * @property-read User $user
 * @property-read IndividualProfile $profile
 */
class PublicationClaim extends Model
{
    use HasPublicUlid;

    /**
     * self_reported  the member says so
     * confirmed      staff checked it; one member per author
     * disputed       another member is confirmed as this author; hidden
     * rejected       hidden by staff; the member can still ask for a check
     */
    public const HIDDEN = ['disputed', 'rejected'];

    protected $attributes = ['status' => 'self_reported'];

    protected $fillable = ['publication_id', 'publication_author_id', 'user_id'];

    public function isHidden(): bool
    {
        return in_array($this->status, self::HIDDEN, true);
    }

    /** @return BelongsTo<Publication, $this> */
    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class);
    }

    /** @return BelongsTo<PublicationAuthor, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(PublicationAuthor::class, 'publication_author_id');
    }

    /** @return BelongsTo<IndividualProfile, $this> */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(IndividualProfile::class, 'user_id', 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
