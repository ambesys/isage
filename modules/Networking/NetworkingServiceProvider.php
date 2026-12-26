<?php

namespace Modules\Networking;

use Modules\Networking\Services\Blocks;
use Modules\Networking\Services\NetworkingPersonalData;
use Modules\Profiles\Contracts\BlockChecker;
use Modules\Shared\ModuleServiceProvider;

class NetworkingServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'networking';
    }

    public function register(): void
    {
        $this->app->scoped(Blocks::class);
        $this->app->bind(BlockChecker::class, Blocks::class);
        $this->app->tag([NetworkingPersonalData::class], 'personal-data');
    }
}
