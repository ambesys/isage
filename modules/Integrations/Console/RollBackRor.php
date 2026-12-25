<?php

namespace Modules\Integrations\Console;

use Illuminate\Console\Command;
use Modules\Integrations\Ror\RorSync;

class RollBackRor extends Command
{
    protected $signature = 'ror:rollback {--force : Do not ask for confirmation}';

    protected $description = 'Go back to the ROR copy from before the last import';

    public function handle(RorSync $sync): int
    {
        if (! $this->option('force') && ! $this->confirm('Replace the live ROR copy with the previous one?')) {
            return self::FAILURE;
        }

        $undone = $sync->rollback();
        if ($undone === null) {
            $this->error('There is no previous copy, or a sync is running.');

            return self::FAILURE;
        }

        $this->info("Release {$undone->version} was undone. The schedule will not import it again; ror:sync --force does.");

        return self::SUCCESS;
    }
}
