<?php

namespace Modules\Membership\Console;

use Illuminate\Console\Command;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Jobs\GenerateCertificate;
use Modules\Membership\Models\Membership;

/**
 * Queues new certificates for every active membership, e.g. after the brand
 * name or logo changes. Previous certificates become "superseded".
 */
class RegenerateCertificates extends Command
{
    protected $signature = 'membership:regenerate-certificates {--force : Do not ask for confirmation}';

    protected $description = 'Queue new certificates for all active memberships (after a branding change)';

    public function handle(): int
    {
        $query = Membership::query()->where('status', MembershipStatus::Active)->whereNotNull('membership_number');
        $count = $query->count();

        if (! $this->option('force') && ! $this->confirm("Queue {$count} certificates?")) {
            return self::FAILURE;
        }

        $query->orderBy('id')->each(fn (Membership $m) => GenerateCertificate::dispatch($m->id, 'branding_change'));
        $this->info("Queued {$count} certificates.");

        return self::SUCCESS;
    }
}
