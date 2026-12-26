<?php

namespace Modules\Publications;

use Modules\Profiles\Contracts\ProfilePublications;
use Modules\Publications\Services\MemberPublications;
use Modules\Publications\Services\PublicationsPersonalData;
use Modules\Shared\ModuleServiceProvider;

class PublicationsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'publications';
    }

    public function register(): void
    {
        $this->app->bind(ProfilePublications::class, MemberPublications::class);
        $this->app->tag([PublicationsPersonalData::class], 'personal-data');
    }
}
