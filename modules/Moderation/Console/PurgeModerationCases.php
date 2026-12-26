<?php

namespace Modules\Moderation\Console;

use Illuminate\Console\Command;
use Modules\Moderation\Models\ModerationCase;

class PurgeModerationCases extends Command
{
    public const KEEP_YEARS = 2;

    protected $signature = 'moderation:purge';

    protected $description = 'Delete closed moderation cases after two years, unless the profile is still hidden or the account still suspended';

    public function handle(): int
    {
        $deleted = ModerationCase::query()->where('status', 'closed')->where('decided_at', '<', now()->subYears(self::KEEP_YEARS))
            ->where(fn ($q) => $q->whereIn('outcome', ['none', 'warn'])->orWhereNotNull('lifted_at'))
            ->whereDoesntHave('appeal', fn ($q) => $q->where('status', 'open')->orWhere('decided_at', '>=', now()->subYears(self::KEEP_YEARS)))
            ->delete();
        $this->info("Deleted {$deleted} cases.");

        return self::SUCCESS;
    }
}
