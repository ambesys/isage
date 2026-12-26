<?php

namespace Modules\Profiles\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Profiles\Services\ProfileViews;

class PurgeProfileViews extends Command
{
    protected $signature = 'profiles:purge-views';

    protected $description = 'Delete daily profile view totals that are older than a year';

    public function handle(): int
    {
        $deleted = DB::table('profile_views')->where('viewed_on', '<', now()->subDays(ProfileViews::KEEP_DAYS)->toDateString())->delete();
        $this->info("Deleted {$deleted} daily totals.");

        return self::SUCCESS;
    }
}
