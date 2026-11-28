<?php

namespace Modules\Organizations;

use Illuminate\Support\Facades\Gate;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Policies\OrganizationPolicy;
use Modules\Shared\ModuleServiceProvider;

class OrganizationsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'organizations';
    }

    protected function bootModule(): void
    {
        Gate::policy(Organization::class, OrganizationPolicy::class);
    }
}
