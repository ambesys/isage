<?php

namespace Modules\Platform\Console;

use Illuminate\Console\Command;
use Modules\Platform\Models\SupportTicket;

class PurgeContactMessages extends Command
{
    public const KEEP_MONTHS = 12;

    protected $signature = 'support:purge';

    protected $description = 'Delete contact messages one year after they were closed';

    public function handle(): int
    {
        $deleted = SupportTicket::query()->where('status', 'closed')->where('closed_at', '<', now()->subMonths(self::KEEP_MONTHS))->delete();
        $this->info("Deleted {$deleted} messages.");

        return self::SUCCESS;
    }
}
