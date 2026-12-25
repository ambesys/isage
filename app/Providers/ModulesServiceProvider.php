<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * Registers every domain module provider listed in config/modules.php.
 */
class ModulesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        foreach (config('modules.providers', []) as $provider) {
            $this->app->register($provider);
        }
    }
}
