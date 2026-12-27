<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Modules\Platform\Database\Seeders\PlatformSettingsSeeder;
use Modules\Platform\Events\SettingsUpdated;
use Modules\Platform\Models\PlatformSetting;
use Modules\Platform\Services\Settings;

it('falls back to definition defaults when nothing is stored', function () {
    expect(settings('brand.name'))->toBe(config('platform.settings')['brand.name']['default'])
        ->and(settings('policy.min_age'))->toBe(16)
        ->and(settings('seo.allow_indexing'))->toBeFalse();
});

it('seeds every defined setting and is idempotent', function () {
    $this->seed(PlatformSettingsSeeder::class);
    $this->seed(PlatformSettingsSeeder::class);

    expect(PlatformSetting::count())->toBe(count(config('platform.settings')));
});

it('never overwrites an administrator value when re-seeded', function () {
    $this->seed(PlatformSettingsSeeder::class);
    settings()->set(['brand.name' => 'Real Brand']);

    $this->seed(PlatformSettingsSeeder::class);

    expect(settings('brand.name'))->toBe('Real Brand');
});

it('reads values from the database, not config', function () {
    PlatformSetting::query()->updateOrCreate(['key' => 'brand.short_name'], ['group' => 'brand', 'type' => 'string', 'value' => 'XYZ', 'is_public' => true]);
    settings()->flush();

    expect(brand('short_name'))->toBe('XYZ');
});

it('updates values, flushes the cache and dispatches an event', function () {
    Event::fake([SettingsUpdated::class]);

    expect(brand('name'))->toBe(config('platform.settings')['brand.name']['default']); // warm cache

    settings()->set(['brand.name' => 'New Name', 'policy.min_age' => 18]);

    expect(brand('name'))->toBe('New Name')
        ->and(settings('policy.min_age'))->toBe(18)
        ->and(app(Settings::class)->all()['brand.name'])->toBe('New Name');

    Event::assertDispatched(SettingsUpdated::class, fn (SettingsUpdated $e) => $e->changes['brand.name']['to'] === 'New Name'
        && $e->touchesGroup('brand') && $e->touchesGroup('policy'));
});

it('rejects invalid values', function (string $key, mixed $value) {
    settings()->set([$key => $value]);
})->throws(ValidationException::class)->with([
    'unknown key' => ['brand.unknown', 'x'],
    'empty name' => ['brand.name', '   '],
    'non-hex colour' => ['brand.primary_color', 'red'],
    'css injection in colour' => ['brand.primary_color', '#000;}body{'],
    'low-contrast colour' => ['brand.primary_color', '#FFEE88'],
    'bad e-mail' => ['email.from_address', 'not-an-email'],
    'removed prefix setting' => ['membership.prefix', 'ABC'],
    'age below minimum' => ['policy.min_age', 10],
]);

it('stores nothing when any value in a batch is invalid', function () {
    try {
        settings()->set(['brand.name' => 'Valid', 'brand.primary_color' => 'nope']);
    } catch (ValidationException) {
    }

    settings()->flush();
    expect(brand('name'))->toBe(config('platform.settings')['brand.name']['default'])
        ->and(PlatformSetting::where('key', 'brand.name')->value('value'))->not->toBe('Valid');
});

it('exposes only public settings to the browser', function () {
    $public = settings()->public();

    expect($public)->toHaveKey('brand.name')
        ->not->toHaveKey('email.from_address')
        ->not->toHaveKey('contact.integration_contact_email')
        ->not->toHaveKey('seo.allow_indexing')
        ->not->toHaveKey('__assets');
});

it('gives a long-running queue worker the current brand for every job', function () {
    config(['queue.default' => 'database']);
    $work = function (): string {
        dispatch(fn () => cache()->put('brand-seen-by-job', brand('name')));
        $this->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--sleep' => 0, '--memory' => 2048])->assertSuccessful();

        return cache('brand-seen-by-job');
    };

    expect($work())->toBe(config('platform.settings')['brand.name']['default']);

    // An administrator saves the brand in another process: the worker's own copy is not told.
    (new Settings(app('cache.store')))->set(['brand.name' => 'Real Brand']);

    expect($work())->toBe('Real Brand');
});

it('opens the settings page after a release that adds a setting', function () {
    settings()->set(['brand.name' => 'Saved Earlier']);
    settings()->all(); // cached now, before the new setting exists
    config(['platform.settings' => config('platform.settings') + ['brand.brand_new' => ['type' => 'string', 'default' => 'Fresh', 'public' => true, 'label' => 'New']]]);
    app()->forgetInstance(Settings::class);

    expect(app(Settings::class)->all())->toHaveKey('brand.brand_new', 'Fresh')->toHaveKey('brand.name', 'Saved Earlier');
    $this->actingAs(staff('super_admin'))->get('/admin/settings')->assertOk();
});
