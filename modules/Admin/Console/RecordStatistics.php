<?php

namespace Modules\Admin\Console;

use Illuminate\Console\Command;
use Modules\Admin\Services\Statistics;

class RecordStatistics extends Command
{
    protected $signature = 'statistics:record';

    protected $description = 'Keep the totals of today for the staff statistics';

    public function handle(Statistics $statistics): int
    {
        $this->info($statistics->record().' totals kept.');

        return self::SUCCESS;
    }
}
