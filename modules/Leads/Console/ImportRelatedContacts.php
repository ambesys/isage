<?php

namespace Modules\Leads\Console;

use Illuminate\Console\Command;
use Modules\Identity\Models\User;
use Modules\Leads\Models\LeadImport;
use Modules\Leads\Services\LeadImporter;
use Modules\Leads\Services\LeadReader;

/** Contacts of another business of the founder, as the privacy policy describes. Not in the admin form, so nobody picks it by mistake. */
class ImportRelatedContacts extends Command
{
    protected $signature = 'leads:import-related {file : CSV file} {source : Where the people come from} {staff : E-mail address of the Super Administrator who decided this}';

    protected $description = 'Add contacts of a business with the same founder. Sends nothing';

    public function handle(LeadReader $reader, LeadImporter $importer): int
    {
        $source = trim((string) $this->argument('source'));
        $staff = User::query()->where('email', $this->argument('staff'))->get()->first(fn (User $user) => $user->can('leads.manage'));
        $problem = match (true) {
            blank(settings('policy.founder_businesses')) => 'The settings do not name the other businesses of the founder, so the privacy policy would not say where these people come from.',
            mb_strlen($source) < 3 || mb_strlen($source) > 120 || preg_match(LeadImport::REFUSED_SOURCE, $source) === 1 => 'Say where the people come from. Scraped or bought addresses are not allowed.',
            $staff === null => 'This is not a Super Administrator.',
            ! is_file((string) $this->argument('file')) => 'The file does not exist.',
            default => null,
        };
        if ($problem !== null) {
            $this->error((string) $problem);

            return self::FAILURE;
        }

        $import = $importer->import($reader->file((string) $this->argument('file')), $source, 'file', LeadImport::RELATED, $staff);
        foreach ($import->counts as $what => $n) {
            $this->line("{$what}: {$n}");
        }

        return self::SUCCESS;
    }
}
