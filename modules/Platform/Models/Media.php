<?php

namespace Modules\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * @property string $disk
 * @property string $path
 * @property string $mime
 * @property int $size
 * @property int|null $width
 * @property int|null $height
 * @property string|null $alt_text
 */
class Media extends Model
{
    use HasPublicUlid;

    protected $table = 'media';

    protected $guarded = ['id'];

    public function url(): string
    {
        return Storage::disk($this->disk)->url($this->path);
    }
}
