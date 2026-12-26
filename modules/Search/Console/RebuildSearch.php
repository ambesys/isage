<?php

namespace Modules\Search\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Modules\Organizations\Models\Organization;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Publications\Models\Publication;
use Modules\Search\Contracts\SearchEngine;
use Modules\Search\Services\SearchDocuments;
use Modules\Search\Support\EntityType;

/** Runs every night as a safety net. Search keeps working meanwhile. */
class RebuildSearch extends Command
{
    protected $signature = 'search:rebuild {type? : person, organization or publication; all when left out}';

    protected $description = 'Write the search copy again and remove what should no longer be found';

    public function handle(SearchDocuments $documents, SearchEngine $engine): int
    {
        $type = $this->argument('type');
        if ($type !== null && ! in_array($type, EntityType::ALL, true)) {
            $this->error('Unknown type. Use one of: '.implode(', ', EntityType::ALL).'.');

            return self::FAILURE;
        }

        foreach ($type === null ? EntityType::ALL : [$type] as $each) {
            $started = now()->startOfSecond();
            $count = 0;
            [$query, $column] = $this->source($each);
            $query->select(['id', $column])->chunkById(200, function ($rows) use ($documents, $each, $column, &$count): void {
                foreach ($rows as $row) {
                    $documents->refresh($each, (int) $row->getAttribute($column));
                    $count++;
                }
            });
            $removed = $engine->forgetOlderThan($each, $started);
            $this->info("{$each}: {$count} checked, {$removed} left over and removed.");
        }

        return self::SUCCESS;
    }

    /** @return array{Builder<covariant \Illuminate\Database\Eloquent\Model>, string} */
    private function source(string $type): array
    {
        return match ($type) {
            EntityType::PERSON => [IndividualProfile::query(), 'user_id'],
            EntityType::ORGANIZATION => [Organization::query()->public(), 'id'],
            default => [Publication::query(), 'id'],
        };
    }
}
