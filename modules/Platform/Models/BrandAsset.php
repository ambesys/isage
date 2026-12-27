<?php

namespace Modules\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * An uploaded brand file (logo, favicon, certificate seal, default OG image).
 *
 * @property string $kind
 * @property string $disk
 * @property string $path
 * @property string|null $mime
 * @property string|null $alt_text
 */
class BrandAsset extends Model
{
    public const KINDS = ['logo_light', 'logo_dark', 'mark', 'favicon', 'og_default', 'certificate_seal'];

    /** Versions of the logo. They are replaced or removed together with it. */
    public const MADE_FROM_LOGO = ['logo_dark', 'mark', 'favicon'];

    protected $fillable = ['kind', 'disk', 'path', 'mime', 'alt_text', 'updated_by'];

    public function url(): string
    {
        return Storage::disk($this->disk)->url($this->path);
    }
}
