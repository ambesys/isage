<?php

namespace Modules\Verification\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * Evidence files are encrypted at application level on the private disk.
 * Never visible to organization representatives or other members.
 *
 * @property int $id
 * @property string $ulid
 * @property int $claim_id
 * @property string $evidence_type
 * @property string|null $file_path
 * @property string|null $original_name_enc
 * @property string|null $mime
 * @property int|null $size
 * @property string|null $sha256
 * @property string|null $url
 * @property string|null $note
 * @property int|null $uploaded_by
 * @property Carbon|null $purge_after
 * @property Carbon|null $purged_at
 * @property Carbon $created_at
 * @property VerificationClaim $claim
 */
class VerificationEvidence extends Model
{
    use HasPublicUlid;

    protected $table = 'verification_evidence';

    protected $fillable = ['claim_id', 'evidence_type', 'file_path', 'original_name_enc', 'mime', 'size', 'sha256', 'url', 'note', 'uploaded_by', 'purge_after', 'purged_at'];

    protected function casts(): array
    {
        return [
            'original_name_enc' => 'encrypted',
            'note' => 'encrypted',
            'purge_after' => 'date',
            'purged_at' => 'datetime',
            'size' => 'integer',
        ];
    }

    /** @return BelongsTo<VerificationClaim, $this> */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(VerificationClaim::class, 'claim_id');
    }

    public function isFile(): bool
    {
        return $this->evidence_type === 'document';
    }
}
