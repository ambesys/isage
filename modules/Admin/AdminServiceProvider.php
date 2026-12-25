<?php

namespace Modules\Admin;

use Modules\Admin\Console\SeedTestData;
use Modules\Shared\ModuleServiceProvider;

class AdminServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'admin';
    }

    protected function bootModule(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SeedTestData::class]);
        }
    }
}
