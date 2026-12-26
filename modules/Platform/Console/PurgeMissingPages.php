<?php

namespace Modules\Platform\Console;

use Illuminate\Console\Command;
use Modules\Platform\Models\MissingPage;
use Modules\Platform\Services\MissingPages;

class PurgeMissingPages extends Command
{
    protected $signature = 'seo:purge-missing-pages';

    protected $description = 'Forget missing addresses that nobody asked for recently';

    public function handle(): int
    {
        $deleted = MissingPage::query()->where('last_seen_at', '<', now()->subDays(MissingPages::KEEP_DAYS))->toBase()->delete();
        $this->info("Forgot {$deleted} addresses.");

        return self::SUCCESS;
    }
}
