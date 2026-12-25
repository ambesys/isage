<?php

namespace Modules\Platform\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Platform\Enums\SettingType;
use Modules\Platform\Models\PlatformSetting;
use Modules\Platform\Services\Settings;

/**
 * Essential system configuration: materialises every defined setting with its
 * placeholder default so administrators can edit it. Idempotent and safe in
 * production — it never overwrites a value an administrator has set.
 */
class PlatformSettingsSeeder extends Seeder
{
    public function run(Settings $settings): void
    {
        foreach ($settings->definitions() as $key => $definition) {
            $type = SettingType::from($definition['type']);

            PlatformSetting::query()->firstOrCreate(
                ['key' => $key],
                [
                    'group' => strtok($key, '.'),
                    'type' => $type->value,
                    'value' => $type->serialize($definition['default'] ?? ''),
                    'is_public' => (bool) ($definition['public'] ?? false),
                ],
            );
        }

        $settings->flush();
    }
}
