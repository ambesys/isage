<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\Platform\Services\Settings;
use Symfony\Component\HttpKernel\Exception\HttpException;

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

if (! function_exists('offline_brand_name')) {
    /**
     * The last known brand name, read from a file. Only for pages that must work
     * without the database (500, 503). Empty until settings were loaded once.
     */
    function offline_brand_name(): string
    {
        $file = (string) config('platform.offline_brand_file');

        return is_file($file) && is_readable($file) ? trim((string) file_get_contents($file)) : '';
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

if (! function_exists('site_indexable')) {
    /** Whether search engines may list anything at all. Each page then has its own rule. */
    function site_indexable(): bool
    {
        return app()->isProduction() && settings('seo.allow_indexing');
    }
}

if (! function_exists('page_exists')) {
    /**
     * Whether a GET route answers this path. Menus use it to hide links to
     * pages that are planned but not built yet.
     */
    function page_exists(string $path): bool
    {
        try {
            return ! Route::getRoutes()->match(Request::create($path))->isFallback && settings()->directoryOpen($path);
        } catch (HttpException) {
            return false;
        }
    }
}
