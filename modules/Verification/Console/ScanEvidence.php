<?php

namespace Modules\Verification\Console;

use Illuminate\Console\Command;
use Modules\Platform\Enums\ScanResult;
use Modules\Platform\Services\VirusScanner;
use Modules\Verification\Models\VerificationEvidence;
use Modules\Verification\Services\ClaimEvents;
use Modules\Verification\Services\EvidenceStore;
use Modules\Verification\Services\VerificationNotifier;
use Throwable;

/** Scans documents that arrived while the virus scanner was off or did not answer. */
class ScanEvidence extends Command
{
    protected $signature = 'verification:scan-evidence';

    protected $description = 'Scan stored verification documents that have not been scanned for viruses yet';

    public function handle(VirusScanner $scanner, EvidenceStore $store, VerificationNotifier $notifier): int
    {
        if (! $scanner->enabled()) {
            $this->info('No virus scanner is set up.');

            return self::SUCCESS;
        }

        $counts = ['clean' => 0, 'infected' => 0, 'unreadable' => 0];
        $waiting = VerificationEvidence::query()->with('claim.request')->whereNotNull('file_path')->whereNull('purged_at')
            ->where(fn ($q) => $q->whereNull('scan_status')->orWhere('scan_status', EvidenceStore::WAITING));

        foreach ($waiting->lazyById(20) as $evidence) {
            try {
                $bytes = $store->read($evidence);
            } catch (Throwable $e) {
                // One missing or damaged file must not keep the others waiting.
                report($e);
                $counts['unreadable']++;

                continue;
            }

            $result = $scanner->scan($bytes);
            if ($result === ScanResult::Unavailable) {
                $this->warn('The scanner does not answer. The remaining documents are tried again later.');
                break;
            }

            if ($result === ScanResult::Infected) {
                $store->purge($evidence);
            }
            $evidence->forceFill(['scan_status' => $result->value, 'scanned_at' => now()])->save();
            $counts[$result->value]++;

            if ($result === ScanResult::Infected) {
                ClaimEvents::record($evidence->claim, 'evidence_infected', null, ['evidence' => $evidence->ulid]);
                $notifier->toRequester($evidence->claim->request, 'A document was deleted', [
                    'Our virus scanner found a problem in a document you sent for: '.$evidence->claim->claim_summary.'. We deleted it, and nobody opened it.',
                    'Please check your device, then add a clean copy to your request.',
                ]);
            }
        }

        $this->info("Clean: {$counts['clean']}. Infected and deleted: {$counts['infected']}. Could not be read: {$counts['unreadable']}.");

        return self::SUCCESS;
    }
}
