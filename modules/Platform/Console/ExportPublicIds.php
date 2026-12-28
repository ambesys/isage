<?php

namespace Modules\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Prints every public ID this site ever issued, one per line, so that another
 * database can reserve them (D3: an ID is never reused). Holds no names.
 */
class ExportPublicIds extends Command
{
    protected $signature = 'public-ids:export';

    protected $description = 'Print every issued member, organization and certificate ID, for public-ids:reserve';

    public function handle(): int
    {
        // Every ID on a record must be in the register. Otherwise the list would be incomplete.
        foreach (['memberships', 'membership_certificates'] as $table) {
            $missing = DB::table($table)->whereNotNull('public_id')
                ->whereNotExists(fn ($q) => $q->from('public_ids')->whereColumn('public_ids.value', "{$table}.public_id"))->count();
            if ($missing > 0) {
                $this->getOutput()->getErrorStyle()->error("{$missing} IDs in {$table} are not in the register. Nothing was printed.");

                return self::FAILURE;
            }
        }

        foreach (DB::table('public_ids')->orderBy('id')->pluck('value') as $value) {
            $this->line($value);
        }

        return self::SUCCESS;
    }
}
