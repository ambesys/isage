<?php

namespace Modules\Integrations\Console;

use Illuminate\Console\Command;
use Modules\Integrations\Subjects\SubjectDirectory;

/** For a newer subject file. A new database gets its subjects from the migration. */
class LoadSubjects extends Command
{
    protected $signature = 'subjects:load';

    protected $description = 'Load the subject list that comes with the code';

    public function handle(SubjectDirectory $subjects): int
    {
        $this->info(number_format($subjects->load()).' subjects loaded.');

        return self::SUCCESS;
    }
}
