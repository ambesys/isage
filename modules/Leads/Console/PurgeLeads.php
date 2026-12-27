<?php

namespace Modules\Leads\Console;

use Illuminate\Console\Command;
use Modules\Leads\Models\Lead;
use Modules\Leads\Models\LeadImport;

class PurgeLeads extends Command
{
    public const KEEP_MONTHS = 12;

    protected $signature = 'leads:purge';

    protected $description = 'Delete leads after twelve months, and imports that have none left';

    public function handle(): int
    {
        $before = now()->subMonths(self::KEEP_MONTHS);
        $deleted = Lead::query()->where('created_at', '<', $before)->delete();
        LeadImport::query()->where('created_at', '<', $before)->whereDoesntHave('leads')->delete();
        $this->info("Deleted {$deleted} leads.");

        return self::SUCCESS;
    }
}
