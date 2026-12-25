<?php

use Modules\Platform\Services\Settings;

if (! function_exists('settings')) {
    /**
     * settings() → the Settings service; settings('key') → a value.
     */
    function settings(?string $key = null, mixed $default = null): mixed
    {
        $service = app(Settings::class);

        return $key === null ? $service : $service->get($key, $default);
    }
}

if (! function_exists('brand')) {
    /**
     * brand('name') is shorthand for settings('brand.name').
     */
    function brand(string $key, mixed $default = null): mixed
    {
        return app(Settings::class)->get('brand.'.$key, $default);
    }
}

if (! function_exists('id_label')) {
    /**
     * Public name of a member's or organization's ID, e.g. "{short name} ID".
     */
    function id_label(): string
    {
        return brand('short_name').' ID';
    }
}
