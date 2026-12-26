<?php

namespace Modules\Publications\Console;

use Illuminate\Console\Command;
use Modules\Integrations\Registries\RegistryUnavailable;
use Modules\Integrations\Registries\WorkFinder;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationClaim;

/** Daily: asks OpenAlex how often publications are cited. Each one is asked again after a month. */
class UpdateCitations extends Command
{
    private const PER_DAY = 1000;

    protected $signature = 'publications:citations';

    protected $description = 'Refresh the citation counts of publications that members list';

    public function handle(WorkFinder $works): int
    {
        $due = Publication::query()->whereNotNull('doi')
            ->where(fn ($q) => $q->whereNull('citations_checked_at')->orWhere('citations_checked_at', '<', now()->subDays(30)))
            ->whereHas('claims', fn ($q) => $q->whereNotIn('status', PublicationClaim::HIDDEN))
            ->orderBy('citations_checked_at')->orderBy('id')->limit(self::PER_DAY)->pluck('doi', 'id');

        $done = 0;
        foreach ($due->chunk(WorkFinder::BATCH) as $batch) {
            try {
                $counts = $works->citations($batch->values()->all());
            } catch (RegistryUnavailable) {
                $this->warn("OpenAlex did not answer. {$done} updated; the rest is tried again tomorrow.");

                return self::SUCCESS;
            }
            foreach ($batch as $id => $doi) {
                // Not through the model: search has no use for this number, so nothing needs to hear about it.
                Publication::query()->whereKey($id)->toBase()->update(['citations' => $counts[$doi] ?? null, 'citations_checked_at' => now()]);
                $done++;
            }
        }
        $this->info("Updated {$done} publications.");

        return self::SUCCESS;
    }
}
