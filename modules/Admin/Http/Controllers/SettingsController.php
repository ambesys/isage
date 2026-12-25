<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Models\User;
use Modules\Platform\Models\BrandAsset;
use Modules\Platform\Services\Audit;
use Modules\Platform\Services\ImageUploader;
use Modules\Platform\Services\Settings;

/**
 * Admin → Settings: brand identity, contact, e-mail display, membership
 * prefix, SEO switches and policy values — all DB-driven.
 * Brand and social settings require settings.brand; everything else settings.general.
 */
class SettingsController
{
    public function edit(Request $request, Settings $settings): Response
    {
        $user = $request->user();
        $values = $settings->all();

        $groups = collect($settings->definitions())
            ->filter(fn ($def, $key) => $this->canEdit($user, $key))
            ->map(fn ($def, $key) => [
                'key' => $key,
                'label' => $def['label'] ?? $key,
                'type' => $def['type'],
                'value' => $values[$key],
            ])
            ->groupBy(fn ($row) => strtok($row['key'], '.'))
            ->map->values();

        return Inertia::render('Admin/Settings', [
            'groups' => $groups,
            'assets' => $settings->get('__assets', []),
            'assetKinds' => $user->can('settings.brand') ? ['logo_light' => 'Logo (light backgrounds)', 'favicon' => 'Favicon', 'og_default' => 'Default social sharing image'] : [],
        ]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate(['values' => ['required', 'array']]);
        $values = $data['values'];

        foreach (array_keys($values) as $key) {
            abort_unless($settings->has($key) && $this->canEdit($request->user(), $key), 403);
        }

        $settings->set($values, $request->user()->id);

        return back()->with('success', 'Settings saved.');
    }

    public function uploadAsset(Request $request, ImageUploader $uploader, Settings $settings, Audit $audit): RedirectResponse
    {
        abort_unless($request->user()->can('settings.brand'), 403);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['logo_light', 'favicon', 'og_default'])],
            'file' => ImageUploader::rules(),
        ]);

        $edge = ['logo_light' => 600, 'favicon' => 256, 'og_default' => 1200][$data['kind']];
        $media = $uploader->store($request->file('file'), 'brand', $request->user()->id, $edge, (string) brand('name'));

        BrandAsset::query()->updateOrCreate(['kind' => $data['kind']], [
            'media_id' => $media->id,
            'disk' => $media->disk,
            'path' => $media->path,
            'mime' => $media->mime,
            'alt_text' => (string) brand('name'),
            'updated_by' => $request->user()->id,
        ]);

        $settings->flush();
        $audit->record('settings.brand_asset_uploaded', null, ['kind' => $data['kind'], 'media' => $media->ulid], $request->user()->id, 'admin');

        return back()->with('success', 'Image uploaded.');
    }

    public function removeAsset(Request $request, string $kind, Settings $settings, Audit $audit): RedirectResponse
    {
        abort_unless($request->user()->can('settings.brand'), 403);
        BrandAsset::query()->where('kind', $kind)->delete();
        $settings->flush();
        $audit->record('settings.brand_asset_removed', null, ['kind' => $kind], $request->user()->id, 'admin');

        return back()->with('success', 'Image removed. The placeholder is shown again.');
    }

    private function canEdit(User $user, string $key): bool
    {
        return str_starts_with($key, 'brand.') || str_starts_with($key, 'social.') ? $user->can('settings.brand') : $user->can('settings.general');
    }
}
