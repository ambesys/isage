<?php

namespace Modules\Integrations\Journals;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Integrations\Registries\RegistryClient;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Integrations\Support\ProviderHttp;
use RuntimeException;

/**
 * Replaces the local copy of Crossref's title list (names and ISSNs). Until the
 * final swap the live copy is not touched, so any failure leaves it in use.
 */
class JournalListSync
{
    public const LIVE = 'crossref_journals';

    public const STAGING = 'crossref_journals_staging';

    private const BATCH = 500;

    /** The start of the file's first line. If Crossref changes it, nothing is imported. */
    private const COLUMNS = ['JournalTitle', 'JournalID', 'Publisher', 'pissn', 'eissn'];

    /**
     * @return array{total: int, before: int, without_issn: int, file_date: string}|null null when another run is still busy
     *
     * @throws RuntimeException with a message for staff
     */
    public function run(): ?array
    {
        $lock = Cache::lock('journal-list-sync', 3600);
        if (! $lock->get()) {
            return null;
        }

        $disk = Storage::disk('local');
        $disk->makeDirectory('journals');
        $file = 'journals/titles.csv';

        try {
            $date = $this->download($disk->path($file));
            DB::table(self::STAGING)->truncate();
            $withoutIssn = $this->load($disk->path($file));

            $before = DB::table(self::LIVE)->count();
            $total = DB::table(self::STAGING)->count();
            $drop = (int) config('integrations.journal_list.max_drop_percent');
            if ($total === 0 || $total < $before * (100 - $drop) / 100) {
                throw new RuntimeException("The new list has {$total} journals and the current copy has {$before}. That is not plausible, so nothing was imported.");
            }
            $this->publish();

            return ['total' => $total, 'before' => $before, 'without_issn' => $withoutIssn, 'file_date' => $date];
        } finally {
            $disk->delete($file);
            rescue(fn () => DB::table(self::STAGING)->truncate());
            $lock->release();
        }
    }

    private function download(string $path): string
    {
        $response = ProviderHttp::make()->timeout(600)->sink($path)->get((string) config('integrations.journal_list.url'))->throw();

        clearstatcache(true, $path);
        $size = is_file($path) ? (int) filesize($path) : 0;
        $announced = (int) $response->header('Content-Length');
        if ($size === 0 || $size > (int) config('integrations.journal_list.max_download_bytes') || ($announced > 0 && $announced !== $size)) {
            throw new RuntimeException('The downloaded list is incomplete or has an implausible size.');
        }

        return $response->header('Last-Modified') ?: 'unknown';
    }

    /** Reads the file into the staging table. Journals without a valid ISSN are left out, and counted. */
    private function load(string $path): int
    {
        $file = fopen($path, 'rb') ?: throw new RuntimeException('The downloaded list cannot be opened.');
        $types = IdentifierTypes::organization();
        [$rows, $seen, $withoutIssn, $width] = [[], [], 0, 0];

        try {
            for ($line = 1; ($cells = fgetcsv($file, null, ',', '"', '')) !== false; $line++) {
                if ($line === 1) {
                    if (array_slice($cells, 0, count(self::COLUMNS)) !== self::COLUMNS) {
                        throw new RuntimeException('The list has other columns than expected, so nothing was imported.');
                    }
                    $width = count($cells);

                    continue;
                }
                if (count($cells) !== $width || ! ctype_digit((string) $cells[1])) {
                    throw new RuntimeException("Line {$line} of the list is broken, so nothing was imported.");
                }

                [$name, $id, $publisher, $print, $online] = $cells;
                $title = $this->clean($name);
                $print = $types->normalise('issn_print', (string) $print);
                $online = $types->normalise('issn_online', (string) $online);
                if ($print === $online) {
                    $print = null; // The same number twice: a registration accepts it once.
                }
                if ($title === null || ($print ?? $online) === null) {
                    $withoutIssn++;

                    continue;
                }
                if (isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;

                $rows[] = ['id' => (int) $id, 'title' => $title, 'publisher' => $this->clean($publisher), 'issn_print' => $print, 'issn_online' => $online];
                if (count($rows) === self::BATCH) {
                    DB::table(self::STAGING)->insert($rows);
                    $rows = [];
                }
            }
        } finally {
            fclose($file);
        }

        if ($rows !== []) {
            DB::table(self::STAGING)->insert($rows);
        }

        return $withoutIssn;
    }

    /** Some names hold invisible characters, and a few are not valid UTF-8. */
    private function clean(?string $text): ?string
    {
        return RegistryClient::text(preg_replace('/\p{Cf}+/u', '', mb_scrub((string) $text)));
    }

    /** Swaps the two tables, so readers see the old list or the new one and never a mix. */
    private function publish(): void
    {
        $steps = [[self::LIVE, self::LIVE.'_swap'], [self::STAGING, self::LIVE], [self::LIVE.'_swap', self::STAGING]];
        if (DB::getDriverName() === 'mysql') {
            DB::statement('RENAME TABLE '.implode(', ', array_map(fn ($s) => "`{$s[0]}` TO `{$s[1]}`", $steps)));

            return;
        }

        DB::transaction(fn () => array_map(fn ($s) => Schema::rename($s[0], $s[1]), $steps));
    }
}
