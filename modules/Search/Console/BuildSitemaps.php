<?php

namespace Modules\Search\Console;

use Illuminate\Console\Command;
use Modules\Search\Sitemaps\SitemapFiles;

class BuildSitemaps extends Command
{
    protected $signature = 'sitemaps:build';

    protected $description = 'Write the sitemaps again, or remove them while search engines must stay away';

    public function handle(SitemapFiles $files): int
    {
        if (! site_indexable()) {
            $files->clear();
            $this->info('This site is hidden from search engines, so it has no sitemaps.');

            return self::SUCCESS;
        }

        foreach ($files->build() as $type => $count) {
            $this->info("{$type}: {$count}");
        }

        return self::SUCCESS;
    }
}
