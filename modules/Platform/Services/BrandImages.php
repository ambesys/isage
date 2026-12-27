<?php

namespace Modules\Platform\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Platform\Models\BrandAsset;
use Modules\Platform\Models\Media;
use Throwable;

/** Saves uploaded brand images and reads them for documents such as certificates. */
class BrandImages
{
    /** Longest side in pixels for pictures; an SVG is kept as shapes. */
    private const EDGE = ['logo_light' => 600, 'logo_dark' => 600, 'mark' => 256, 'favicon' => 256, 'og_default' => 1200, 'certificate_seal' => 1200];

    /** The settings screen may send an SVG for these. */
    private const SVG = ['logo_light', 'logo_dark', 'favicon', 'certificate_seal'];

    public function __construct(private ImageUploader $uploader, private SvgCleaner $cleaner, private Settings $settings) {}

    /** @return array<int, mixed> validation rules for one file */
    public static function rules(string $kind, ?UploadedFile $file): array
    {
        return in_array($kind, self::SVG, true) && self::isSvg($file)
            ? ['required', 'file', 'max:'.SvgCleaner::MAX_KB]
            : ImageUploader::rules();
    }

    /**
     * @param  array<string, UploadedFile>  $files  by kind. A new logo replaces its whole family,
     *                                              so an old white version or tab icon never stays behind.
     * @return array<string, Media>
     */
    public function save(array $files, int $userId): array
    {
        $name = (string) brand('name');
        $saved = DB::transaction(function () use ($files, $userId, $name) {
            $saved = [];
            foreach ($files as $kind => $file) {
                $saved[$kind] = self::isSvg($file)
                    ? $this->uploader->storeBytes($this->cleaner->clean((string) file_get_contents($file->getRealPath())), 'svg', 'image/svg+xml', 'brand', $userId, $name)
                    : $this->uploader->store($file, 'brand', $userId, self::EDGE[$kind], $name, 'png');
                BrandAsset::query()->updateOrCreate(['kind' => $kind], [
                    'media_id' => $saved[$kind]->id,
                    'disk' => $saved[$kind]->disk,
                    'path' => $saved[$kind]->path,
                    'mime' => $saved[$kind]->mime,
                    'alt_text' => $name,
                    'updated_by' => $userId,
                ]);
            }
            if (isset($files['logo_light'])) {
                BrandAsset::query()->whereIn('kind', array_diff(BrandAsset::MADE_FROM_LOGO, array_keys($files)))->delete();
            }

            return $saved;
        });
        $this->settings->flush();

        return $saved;
    }

    public function remove(string $kind): void
    {
        BrandAsset::query()->whereIn('kind', $kind === 'logo_light' ? ['logo_light', ...BrandAsset::MADE_FROM_LOGO] : [$kind])->delete();
        $this->settings->flush();
    }

    /** The image itself, for documents that cannot load a URL. */
    public function dataUri(string $kind): ?string
    {
        try {
            $asset = BrandAsset::query()->where('kind', $kind)->first();
            $file = $asset ? null : config('platform.brand_files.'.$kind);
            $bytes = $asset ? Storage::disk($asset->disk)->get($asset->path) : ($file ? file_get_contents(public_path($file)) : null);
            $mime = $asset ? $asset->mime : (str_ends_with((string) $file, '.svg') ? 'image/svg+xml' : 'image/png');

            return $bytes ? 'data:'.$mime.';base64,'.base64_encode($bytes) : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function isSvg(?UploadedFile $file): bool
    {
        return strtolower((string) $file?->getClientOriginalExtension()) === 'svg';
    }
}
