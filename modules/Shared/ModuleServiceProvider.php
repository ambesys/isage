<?php

namespace Modules\Shared;

use Illuminate\Support\ServiceProvider;

/**
 * Base provider for domain modules.
 *
 * Conventions (all optional per module):
 *   modules/{Name}/Database/Migrations   → loaded automatically
 *   modules/{Name}/routes/web.php        → public web routes (Blade)
 *   modules/{Name}/routes/app.php        → member area (Inertia), prefixed /app
 *   modules/{Name}/routes/admin.php      → admin area (Inertia), prefixed /admin
 *   modules/{Name}/resources/views       → view namespace "{name}::"
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    /** Lower-case module name, used as the view namespace. */
    abstract protected function moduleName(): string;

    protected function modulePath(string $path = ''): string
    {
        $reflection = new \ReflectionClass(static::class);

        return dirname($reflection->getFileName()).($path !== '' ? DIRECTORY_SEPARATOR.$path : '');
    }

    public function boot(): void
    {
        if (is_dir($migrations = $this->modulePath('Database/Migrations'))) {
            $this->loadMigrationsFrom($migrations);
        }

        if (is_dir($views = $this->modulePath('resources/views'))) {
            $this->loadViewsFrom($views, $this->moduleName());
        }

        $this->bootRoutes();
        $this->bootModule();
    }

    protected function bootRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        $router = $this->app['router'];

        if (is_file($web = $this->modulePath('routes/web.php'))) {
            $router->middleware('web')->group($web);
        }

        if (is_file($app = $this->modulePath('routes/app.php'))) {
            $router->middleware(['web', 'inertia'])->prefix('app')->name('app.')->group($app);
        }

        if (is_file($admin = $this->modulePath('routes/admin.php'))) {
            $router->middleware(['web', 'inertia'])->prefix('admin')->name('admin.')->group($admin);
        }
    }

    /** Module-specific boot logic. */
    protected function bootModule(): void {}
}
