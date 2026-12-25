<?php

namespace Modules\Integrations\Console;

use Illuminate\Console\Command;
use Modules\Integrations\Ror\RorSync;

class SyncRor extends Command
{
    protected $signature = 'ror:sync {--force : Import the newest release even if it was handled before}';

    protected $description = 'Import the newest ROR release into the local copy, if there is one';

    public function handle(RorSync $sync): int
    {
        $import = $sync->run((bool) $this->option('force'));

        if ($import === null) {
            $this->warn('Another ROR sync is running.');

            return self::FAILURE;
        }

        $this->line("Status: {$import->status->value}. Release: ".($import->version ?? 'unknown').'.');
        foreach ($import->counts ?? [] as $name => $count) {
            $this->line("  {$name}: ".number_format($count));
        }
        if ($import->error) {
            $this->error($import->error);
        }

        return $import->status->isProblem() ? self::FAILURE : self::SUCCESS;
    }
}
