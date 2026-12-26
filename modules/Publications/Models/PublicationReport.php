<?php

namespace Modules\Publications\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Identity\Models\User;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * A member tells staff that something on a publication page is wrong.
 *
 * @property int $id
 * @property string $ulid
 * @property int $publication_id
 * @property int|null $publication_claim_id
 * @property int $reporter_user_id
 * @property string $kind
 * @property string $message
 * @property string $status
 * @property string|null $decision_note
 * @property Carbon $created_at
 * @property-read Publication $publication
 * @property-read PublicationClaim|null $claim
 * @property-read User $reporter
 */
class PublicationReport extends Model
{
    use HasPublicUlid;

    public const KINDS = ['details' => 'The details are wrong', 'not_author' => 'A member is not this author'];

    protected $fillable = ['publication_id', 'publication_claim_id', 'reporter_user_id', 'kind', 'message'];

    /** @return BelongsTo<Publication, $this> */
    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class);
    }

    /** @return BelongsTo<PublicationClaim, $this> */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(PublicationClaim::class, 'publication_claim_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }
}
