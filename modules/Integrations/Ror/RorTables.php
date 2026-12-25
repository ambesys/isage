<?php

namespace Modules\Integrations\Ror;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The live, staging and previous copy of the ROR records. Swapping renames the
 * tables, so readers see the old copy or the new one and never a mix.
 */
class RorTables
{
    public const LIVE = 'ror_records';

    public const STAGING = 'ror_records_staging';

    public const PREVIOUS = 'ror_records_previous';

    private const SPARE = 'ror_records_swap';

    public function emptyStaging(): void
    {
        DB::table(self::STAGING)->truncate();
    }

    /** @param array<int, array<string, string|int|null>> $rows */
    public function addToStaging(array $rows): void
    {
        DB::table(self::STAGING)->insert($rows);
    }

    /** Staging becomes live, live becomes previous, and the old previous copy becomes staging. */
    public function publishStaging(): void
    {
        $this->rename([[self::LIVE, self::SPARE], [self::STAGING, self::LIVE], [self::PREVIOUS, self::STAGING], [self::SPARE, self::PREVIOUS]]);
    }

    public function restorePrevious(): void
    {
        $this->rename([[self::LIVE, self::SPARE], [self::PREVIOUS, self::LIVE], [self::SPARE, self::PREVIOUS]]);
    }

    /** @return array{total: int, active: int, added: int, changed: int, retired: int, removed: int} staging compared with live */
    public function compare(): array
    {
        $joined = fn () => DB::table(self::STAGING.' as new')->join(self::LIVE.' as old', 'old.ror_id', '=', 'new.ror_id');

        return [
            'total' => DB::table(self::STAGING)->count(),
            'active' => DB::table(self::STAGING)->where('status', 'active')->count(),
            'added' => DB::table(self::STAGING.' as new')->leftJoin(self::LIVE.' as old', 'old.ror_id', '=', 'new.ror_id')->whereNull('old.ror_id')->count(),
            'changed' => $joined()->whereColumn('old.record_hash', '<>', 'new.record_hash')->count(),
            'retired' => $joined()->where('old.status', 'active')->where('new.status', '<>', 'active')->count(),
            'removed' => DB::table(self::LIVE.' as old')->leftJoin(self::STAGING.' as new', 'new.ror_id', '=', 'old.ror_id')->whereNull('new.ror_id')->count(),
        ];
    }

    /** @param array<int, array{0: string, 1: string}> $steps */
    private function rename(array $steps): void
    {
        if (DB::getDriverName() === 'mysql') {
            // One statement, so MySQL does all of it at once or none of it.
            DB::statement('RENAME TABLE '.implode(', ', array_map(fn ($s) => "`{$s[0]}` TO `{$s[1]}`", $steps)));

            return;
        }

        DB::transaction(function () use ($steps): void {
            foreach ($steps as [$from, $to]) {
                Schema::rename($from, $to);
            }
        });
    }
}
