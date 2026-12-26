<?php

namespace Modules\Networking\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Networking\Services\Connections;

class PurgeConnectionRequests extends Command
{
    protected $signature = 'connections:purge';

    protected $description = 'Delete connection requests that have ended';

    public function handle(): int
    {
        $deleted = DB::table('connection_requests')->where('asked_at', '<=', now()->subDays(Connections::WAIT_DAYS))->delete();
        $this->info("Deleted {$deleted} requests.");

        return self::SUCCESS;
    }
}
