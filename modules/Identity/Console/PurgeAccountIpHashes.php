<?php

namespace Modules\Identity\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Daily: clears old IP hashes from sign-up and consent records. The consent
 * itself keeps its date and policy version.
 */
class PurgeAccountIpHashes extends Command
{
    protected $signature = 'accounts:purge-ip-hashes';

    protected $description = 'Clear IP hashes older than the retention period from sign-up and consent records';

    public function handle(): int
    {
        $before = now()->subDays((int) config('privacy.ip_hash_days'));

        // Query builder on purpose: soft-deleted accounts count too, and updated_at must not move.
        $accounts = DB::table('users')->whereNotNull('registration_ip_hash')->where('created_at', '<=', $before)->update(['registration_ip_hash' => null]);
        $consents = DB::table('user_consents')->whereNotNull('ip_hash')->where('created_at', '<=', $before)->update(['ip_hash' => null]);
        $this->info("Cleared {$accounts} sign-up and {$consents} consent IP hashes.");

        return self::SUCCESS;
    }
}
