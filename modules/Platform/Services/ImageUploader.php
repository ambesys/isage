<?php

namespace Modules\Platform\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Platform\Models\Media;

/**
 * Stores public images safely: the original upload is never kept. The image is
 * decoded and re-encoded with GD, which strips EXIF/GPS metadata and any
 * payload appended to the file, then saved under a random name.
 */
class ImageUploader
{
    public const ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp'];

    public const MAX_KB = 4096;

    /**
     * Validation rules for an image input (use in Form Requests).
     *
     * @return array<int, string>
     */
    public static function rules(): array
    {
        return ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:'.implode(',', self::ALLOWED_MIME), 'max:'.self::MAX_KB, 'dimensions:min_width=64,min_height=64,max_width=8000,max_height=8000'];
    }

    public function store(UploadedFile $file, string $folder, ?int $ownerUserId, int $maxEdge = 1200, ?string $altText = null, string $format = 'webp'): Media
    {
        $mime = $file->getMimeType();
        if (! in_array($mime, self::ALLOWED_MIME, true)) {
            throw ValidationException::withMessages(['file' => 'Unsupported image type.']);
        }

        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($source === false) {
            throw ValidationException::withMessages(['file' => 'The image could not be read.']);
        }

        [$width, $height] = [imagesx($source), imagesy($source)];
        $scale = min(1, $maxEdge / max($width, $height));
        $newW = max(1, (int) round($width * $scale));
        $newH = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($newW, $newH);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newW, $newH, $width, $height);

        ob_start();
        // PNG for images that mail apps, phones and social sites must be able to open.
        $format === 'png' ? imagepng($canvas, null, 9) : imagewebp($canvas, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($source);
        imagedestroy($canvas);

        return $this->storeBytes($bytes, $format, 'image/'.$format, $folder, $ownerUserId, $altText, $newW, $newH);
    }

    /** For bytes this application has already re-encoded or cleaned, never for a raw upload. */
    public function storeBytes(string $bytes, string $extension, string $mime, string $folder, ?int $ownerUserId, ?string $altText = null, ?int $width = null, ?int $height = null): Media
    {
        $path = trim($folder, '/').'/'.Str::lower((string) Str::ulid()).'.'.$extension;
        Storage::disk('public')->put($path, $bytes);

        return Media::query()->create([
            'disk' => 'public',
            'path' => $path,
            'mime' => $mime,
            'size' => strlen($bytes),
            'width' => $width,
            'height' => $height,
            'sha256' => hash('sha256', $bytes),
            'owner_user_id' => $ownerUserId,
            'alt_text' => $altText,
        ]);
    }

    public function delete(?Media $media): void
    {
        if ($media === null) {
            return;
        }
        Storage::disk($media->disk)->delete($media->path);
        $media->delete();
    }
}
