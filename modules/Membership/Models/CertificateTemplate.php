<?php

namespace Modules\Membership\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Membership\Enums\HolderType;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property HolderType $holder_type
 * @property int $version
 * @property array<string, mixed>|null $layout
 * @property string $body_text
 * @property string $disclaimer_text
 * @property bool $is_active
 */
class CertificateTemplate extends Model
{
    use HasPublicUlid;

    /** Placeholders allowed in body text and disclaimer. */
    public const PLACEHOLDERS = ['{brand}', '{member_name}', '{id_label}', '{member_id}', '{category}', '{issue_date}', '{verify_url}', '{verify_page}'];

    protected $fillable = ['name', 'holder_type', 'membership_type_id', 'version', 'layout', 'body_text', 'disclaimer_text', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['holder_type' => HolderType::class, 'layout' => 'array', 'is_active' => 'boolean', 'version' => 'integer'];
    }

    public static function activeFor(HolderType $holder): ?self
    {
        return self::query()->where('holder_type', $holder)->where('is_active', true)->latest('id')->first();
    }
}
