<?php

namespace Modules\Platform\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Platform\Models\PublicIdReservation;
use Modules\Platform\Services\Audit;
use Modules\Shared\Support\PublicId;

/**
 * Reserves IDs that another database issued, so that this site never gives
 * them to anybody. Run it on the empty site, before the first account.
 * All or nothing: one bad line, and nothing is reserved. Safe to run again.
 */
class ReservePublicIds extends Command
{
    protected $signature = 'public-ids:reserve {file : A list made by public-ids:export, or "-" to read it from standard input}';

    protected $description = 'Reserve IDs issued elsewhere, so that they are never issued here';

    public function handle(Audit $audit): int
    {
        $file = (string) $this->argument('file');
        $text = $file === '-' ? stream_get_contents(STDIN) : (is_file($file) ? file_get_contents($file) : false);
        if ($text === false) {
            $this->error('The list cannot be read.');

            return self::FAILURE;
        }

        $rows = [];
        foreach (preg_split('/\R/', trim($text)) ?: [] as $number => $line) {
            $id = PublicId::normalise($line);
            $kind = PublicId::kindOf($id);
            if ($kind === null) {
                $this->error('Line '.($number + 1).' is not a valid ID. Nothing was reserved.');

                return self::FAILURE;
            }
            $rows[$id] = ['value' => $id, 'kind' => $kind->value, 'format_version' => PublicId::FORMAT_VERSION, 'created_at' => now()];
        }

        // An ID that somebody here already has can no longer be kept free.
        foreach (['memberships', 'membership_certificates'] as $table) {
            foreach (array_chunk(array_keys($rows), 500) as $ids) {
                if (DB::table($table)->whereIn('public_id', $ids)->exists()) {
                    $this->error('This site has already issued an ID from the list. Nothing was reserved.');

                    return self::FAILURE;
                }
            }
        }

        $new = DB::transaction(function () use ($rows, $audit) {
            $new = 0;
            foreach (array_chunk($rows, 500) as $part) {
                $new += PublicIdReservation::query()->insertOrIgnore($part);
            }
            $audit->record('public_ids.reserved', null, ['listed' => count($rows), 'new' => $new], null, 'system');

            return $new;
        });

        $this->info(count($rows)." IDs in the list: {$new} reserved now, ".(count($rows) - $new).' already reserved.');

        return self::SUCCESS;
    }
}
