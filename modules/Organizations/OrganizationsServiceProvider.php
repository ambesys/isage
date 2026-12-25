<?php

namespace Modules\Organizations;

use Illuminate\Support\Facades\Gate;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Policies\OrganizationPolicy;
use Modules\Organizations\Ror\FollowRorChanges;
use Modules\Organizations\Services\OrganizationsPersonalData;
use Modules\Shared\ModuleServiceProvider;

class OrganizationsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'organizations';
    }

    public function register(): void
    {
        $this->app->tag([OrganizationsPersonalData::class], 'personal-data');
        $this->app->tag([FollowRorChanges::class], 'ror-followers');
    }

    protected function bootModule(): void
    {
        Gate::policy(Organization::class, OrganizationPolicy::class);
    }
}
