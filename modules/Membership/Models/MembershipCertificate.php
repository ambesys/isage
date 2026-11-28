<?php

namespace Modules\Membership\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Membership\Enums\CertificateStatus;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * @property int $id
 * @property string $ulid
 * @property int $membership_id
 * @property int $certificate_template_id
 * @property int $template_version
 * @property Carbon $issued_at
 * @property CertificateStatus $status
 * @property Carbon|null $revoked_at
 * @property string|null $revoke_reason
 * @property string|null $pdf_path
 * @property string|null $pdf_sha256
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
        'membership_id', 'certificate_template_id', 'template_version', 'issued_at', 'status', 'revoked_at', 'revoke_reason',
        'pdf_path', 'pdf_sha256', 'generated_at', 'name_on_certificate', 'category_on_certificate', 'roles_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'revoked_at' => 'datetime',
            'generated_at' => 'datetime',
            'status' => CertificateStatus::class,
            'roles_snapshot' => 'array',
        ];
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
