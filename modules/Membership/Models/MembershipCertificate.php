<?php

namespace Modules\Membership\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Membership\Enums\CertificateStatus;
use Modules\Shared\Concerns\HasPublicUlid;
use Modules\Shared\Support\PublicId;

/**
 * The ULID is internal; `public_id` is what is printed, shared and verified.
 * Rebuilding the PDF raises `revision` and keeps the ID and issue date.
 *
 * @property int $id
 * @property string $ulid
 * @property string $public_id 16 characters, no dashes
 * @property int $revision
 * @property int $membership_id
 * @property int $certificate_template_id
 * @property int $template_version
 * @property Carbon $issued_at
 * @property CertificateStatus $status
 * @property Carbon|null $revoked_at
 * @property string|null $revoke_reason
 * @property string|null $pdf_path
 * @property string|null $pdf_sha256
 * @property string|null $design_hash what the PDF looks like; see CertificateRenderer::designHash()
 * @property Carbon|null $generated_at
 * @property string $name_on_certificate
 * @property string $category_on_certificate
 * @property array<int, string>|null $roles_snapshot
 * @property Membership $membership
 * @property CertificateTemplate $template
 */
class MembershipCertificate extends Model
{
    use HasPublicUlid;

    protected $fillable = [
        'public_id', 'membership_id', 'certificate_template_id', 'template_version', 'revision', 'issued_at', 'status', 'revoked_at', 'revoke_reason',
        'pdf_path', 'pdf_sha256', 'design_hash', 'generated_at', 'name_on_certificate', 'category_on_certificate', 'roles_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'issued_at' => 'datetime',
            'revoked_at' => 'datetime',
            'generated_at' => 'datetime',
            'status' => CertificateStatus::class,
            'roles_snapshot' => 'array',
        ];
    }

    /** @return array{public_id: string, name: string, category: string, issued_at: Carbon} */
    public function printed(string $name): array
    {
        return ['public_id' => $this->public_id, 'name' => $name, 'category' => $this->category_on_certificate, 'issued_at' => $this->issued_at];
    }

    public function displayId(): string
    {
        return PublicId::display($this->public_id);
    }

    /** @return BelongsTo<Membership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    /** @return BelongsTo<CertificateTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class, 'certificate_template_id');
    }
}
