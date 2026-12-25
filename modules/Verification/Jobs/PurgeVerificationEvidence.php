<?php

namespace Modules\Verification\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Verification\Models\VerificationEvidence;
use Modules\Verification\Services\ClaimEvents;
use Modules\Verification\Services\EvidenceStore;

/**
 * Deletes evidence files whose retention period has passed (90 days after the
 * final decision by default). The record, hash and decision history remain.
 */
class PurgeVerificationEvidence implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function handle(EvidenceStore $store): void
    {
        VerificationEvidence::query()->with('claim')->whereNull('purged_at')->whereNotNull('file_path')
            ->whereNotNull('purge_after')->whereDate('purge_after', '<=', now()->toDateString())
            ->orderBy('id')->each(function (VerificationEvidence $evidence) use ($store) {
                $store->purge($evidence);
                ClaimEvents::record($evidence->claim, 'evidence_purged', null, ['evidence' => $evidence->ulid]);
            });
    }
}
