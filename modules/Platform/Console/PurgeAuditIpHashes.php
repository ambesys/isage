<?php

namespace Modules\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Daily: deletes the IP hashes of old audit entries. The entries themselves are kept. */
class PurgeAuditIpHashes extends Command
{
    protected $signature = 'audit:purge-ip-hashes';

    protected $description = 'Delete IP hashes older than the retention period from the audit trail';

    public function handle(): int
    {
        $deleted = DB::table('audit_log_ips')
            ->where('created_at', '<=', now()->subDays((int) config('privacy.ip_hash_days')))
            ->delete();
        $this->info("Deleted {$deleted} audit IP hashes.");

        return self::SUCCESS;
    }
}
