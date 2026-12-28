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
use Modules\Platform\Services\BrandImages;
use Modules\Platform\Services\ImageUploader;
use Modules\Platform\Services\Settings;
use Modules\Platform\Services\SignatureImage;

/**
 * Admin → Settings: brand identity, contact, e-mail display, membership
 * prefix, SEO switches and policy values — all DB-driven.
 * Brand and social settings require settings.brand; everything else settings.general.
 */
class SettingsController
{
    public function edit(Request $request, Settings $settings, SignatureImage $signature): Response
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
                'options' => $def['options'] ?? null,
                'missingKeys' => $settings->isMissingKeys($key),
            ])
            ->groupBy(fn ($row) => strtok($row['key'], '.'))
            ->map->values();

        return Inertia::render('Admin/Settings', [
            'groups' => $groups,
            'assets' => $settings->assets(),
            'uploaded' => array_keys($settings->uploadedAssets()),
            'secrets' => $user->can('settings.general') ? $settings->secrets() : [],
            'signature' => $user->can('settings.general') ? $signature->dataUri() : null,
            'canBrand' => $user->can('settings.brand'),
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

    /** One image, or a new logo together with the versions made from it on the settings screen. */
    public function uploadAsset(Request $request, BrandImages $images, Audit $audit): RedirectResponse
    {
        abort_unless($request->user()->can('settings.brand'), 403);
        $kind = $request->validate(['kind' => ['required', Rule::in(BrandAsset::KINDS)]])['kind'];

        $rules = ['file' => BrandImages::rules($kind, $request->file('file'))];
        if ($kind === 'logo_light') {
            $rules['versions'] = ['sometimes', 'array:'.implode(',', BrandAsset::MADE_FROM_LOGO)];
            foreach (array_keys((array) $request->file('versions')) as $version) {
                $rules["versions.{$version}"] = ImageUploader::rules();
            }
        }
        $data = $request->validate($rules);

        $saved = $images->save([$kind => $data['file']] + ($data['versions'] ?? []), $request->user()->id);
        $audit->record('settings.brand_asset_uploaded', null, ['kind' => $kind, 'versions' => array_keys($data['versions'] ?? []), 'media' => $saved[$kind]->ulid], $request->user()->id, 'admin');

        return back()->with('success', 'Image saved.');
    }

    public function removeAsset(Request $request, string $kind, BrandImages $images, Audit $audit): RedirectResponse
    {
        abort_unless($request->user()->can('settings.brand') && in_array($kind, BrandAsset::KINDS, true), 403);
        $images->remove($kind);
        $audit->record('settings.brand_asset_removed', null, ['kind' => $kind], $request->user()->id, 'admin');

        return back()->with('success', 'Image removed. The built-in one is shown again.');
    }

    /** The scanned signature for certificates. Uploading it also chooses it. */
    public function uploadSignature(Request $request, SignatureImage $signature, Settings $settings, Audit $audit): RedirectResponse
    {
        $request->validate(['file' => ImageUploader::rules()]);
        $signature->save($request->file('file'));
        $settings->set(['membership.signature_style' => 'image'], $request->user()->id);
        $audit->record('settings.signature_uploaded', null, [], $request->user()->id, 'admin');

        return back()->with('success', 'Signature saved. Certificates show it the next time they are opened.');
    }

    public function removeSignature(Request $request, SignatureImage $signature, Settings $settings, Audit $audit): RedirectResponse
    {
        $signature->remove();
        $settings->set(['membership.signature_style' => 'typed'], $request->user()->id);
        $audit->record('settings.signature_removed', null, [], $request->user()->id, 'admin');

        return back()->with('success', 'Signature deleted. Certificates show the typed name again.');
    }

    private function canEdit(User $user, string $key): bool
    {
        return str_starts_with($key, 'brand.') || str_starts_with($key, 'social.') ? $user->can('settings.brand') : $user->can('settings.general');
    }
}
