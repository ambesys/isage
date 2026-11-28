<?php

namespace Modules\Admin;

use Modules\Shared\ModuleServiceProvider;

class AdminServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'admin';
    }
}
