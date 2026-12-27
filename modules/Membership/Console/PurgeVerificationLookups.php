<?php

namespace Modules\Membership\Console;

use Illuminate\Console\Command;
use Modules\Membership\Models\CertificateVerification;

/** Daily: deletes old records of checks on /verify, with their IP hashes. */
class PurgeVerificationLookups extends Command
{
    protected $signature = 'membership:purge-lookups';

    protected $description = 'Delete records of ID lookups older than the retention period';

    public function handle(): int
    {
        $deleted = CertificateVerification::query()
            ->where('created_at', '<=', now()->subDays((int) config('privacy.lookup_days')))
            ->delete();

        $this->info("Deleted {$deleted} lookup records.");

        return self::SUCCESS;
    }
}
