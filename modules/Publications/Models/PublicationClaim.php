<?php

namespace Modules\Publications\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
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
 * @property Carbon $created_at
 * @property-read Publication $publication
 * @property-read PublicationAuthor $author
 * @property-read User $user
 */
class PublicationClaim extends Model
{
    use HasPublicUlid;

    protected $fillable = ['publication_id', 'publication_author_id', 'user_id'];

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

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
