<?php

namespace Modules\Membership\Console;

use Illuminate\Console\Command;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Jobs\GenerateCertificate;
use Modules\Membership\Models\Membership;

/**
 * Rebuilds the PDF of every valid certificate, e.g. after the brand name or
 * logo changes. IDs and issue dates stay, so existing QR codes keep working.
 */
class RegenerateCertificates extends Command
{
    protected $signature = 'membership:regenerate-certificates {--force : Do not ask for confirmation}';

    protected $description = 'Rebuild all valid certificate PDFs, keeping their IDs (after a branding change)';

    public function handle(): int
    {
        $query = Membership::query()->where('status', MembershipStatus::Active)->whereHas('currentCertificate');
        $count = $query->count();

        if (! $this->option('force') && ! $this->confirm("Rebuild {$count} certificates?")) {
            return self::FAILURE;
        }

        $query->orderBy('id')->each(fn (Membership $m) => GenerateCertificate::dispatch($m->id, 'branding_change'));
        $this->info("Queued {$count} certificates.");

        return self::SUCCESS;
    }
}
