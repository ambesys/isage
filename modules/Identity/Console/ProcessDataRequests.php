<?php

namespace Modules\Identity\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Modules\Identity\Actions\AccountDeletion;
use Modules\Identity\Models\AccountDeletionRequest;
use Modules\Identity\Models\DataExportRequest;
use Throwable;

/**
 * Completes deletions whose cooling-off period has ended and removes expired export archives.
 */
class ProcessDataRequests extends Command
{
    protected $signature = 'accounts:process-data-requests';

    protected $description = 'Anonymise accounts after the deletion cooling-off period and delete expired data exports';

    public function handle(AccountDeletion $deletion): int
    {
        $done = 0;
        AccountDeletionRequest::query()->where('status', 'cooling_off')->where('scheduled_for', '<=', now())->orderBy('id')
            ->each(function (AccountDeletionRequest $request) use ($deletion, &$done) {
                try {
                    $deletion->complete($request);
                    $done++;
                } catch (Throwable $e) {
                    report($e);
                    $this->error("Deletion {$request->ulid} failed: {$e->getMessage()}");
                }
            });

        $expired = 0;
        DataExportRequest::query()->where('status', 'ready')->where('expires_at', '<=', now())
            ->each(function (DataExportRequest $export) use (&$expired) {
                if ($export->file_path) {
                    Storage::disk('private_documents')->delete($export->file_path);
                }
                $export->forceFill(['status' => 'expired', 'file_path' => null])->save();
                $expired++;
            });

        $this->info("Anonymised {$done} account(s); removed {$expired} expired export(s).");

        return self::SUCCESS;
    }
}
