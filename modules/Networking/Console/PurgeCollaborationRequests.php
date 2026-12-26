<?php

namespace Modules\Networking\Console;

use Illuminate\Console\Command;
use Modules\Networking\Models\CollaborationRequest;

class PurgeCollaborationRequests extends Command
{
    public const KEEP_MONTHS = 12;

    protected $signature = 'collaborations:purge';

    protected $description = 'Delete collaboration requests a year after they ended, were closed or were returned';

    public function handle(): int
    {
        $before = now()->subMonths(self::KEEP_MONTHS);
        $deleted = CollaborationRequest::query()->where(fn ($q) => $q->where('status', 'open')->where('expires_at', '<', $before))
            ->orWhere(fn ($q) => $q->whereIn('status', ['closed', 'returned'])->where('updated_at', '<', $before))->delete();
        $this->info("Deleted {$deleted} requests.");

        return self::SUCCESS;
    }
}
