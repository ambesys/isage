<?php

namespace Modules\Search\Console;

use Illuminate\Console\Command;
use Modules\Search\Seo\PageCheck;

class CheckPages extends Command
{
    protected $signature = 'seo:check';

    protected $description = 'Check the titles and descriptions of all pages that search engines may list';

    public function handle(PageCheck $check): int
    {
        $result = $check->run();
        $this->info(array_sum($result['listed']).' pages may be listed.');

        return self::SUCCESS;
    }
}
