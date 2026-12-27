<?php

namespace Modules\Integrations\Console;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\User;
use Modules\Integrations\Journals\JournalListSync;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Platform\Services\Audit;
use RuntimeException;
use Throwable;

class SyncJournalList extends Command
{
    protected $signature = 'journals:sync';

    protected $description = "Replace the local copy of Crossref's journal names and ISSNs";

    public function handle(JournalListSync $sync, Audit $audit): int
    {
        try {
            $result = $sync->run();
        } catch (Throwable $e) {
            report($e);
            $reason = match (true) {
                $e instanceof ConnectionException, $e instanceof RequestException => 'Crossref did not send the list.',
                $e::class === RuntimeException::class => $e->getMessage(),
                default => 'Unexpected error: '.class_basename($e).'. Details are in the application log.',
            };
            $this->error($reason);
            $this->tellStaff($reason);

            return self::FAILURE;
        }

        if ($result === null) {
            $this->warn('Another run is busy.');

            return self::FAILURE;
        }

        $audit->record('journal_list.imported', null, $result);
        $this->info(number_format($result['total']).' journals (before: '.number_format($result['before']).'). Left out without a valid ISSN: '.number_format($result['without_issn']).'.');

        return self::SUCCESS;
    }

    private function tellStaff(string $reason): void
    {
        $staff = User::permission('integrations.manage')->get()->merge(User::role('super_admin')->get())->unique('id');
        rescue(fn () => Notification::send($staff, new PlatformNotice('data_import', 'Journal list: update failed', [
            $reason, 'The last good copy is still in use. After solving the cause, run it again with: php artisan journals:sync',
        ])));
    }
}
