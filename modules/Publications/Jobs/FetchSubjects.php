<?php

namespace Modules\Publications\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Modules\Integrations\Models\SubjectArea;
use Modules\Integrations\Registries\RegistryUnavailable;
use Modules\Integrations\Registries\WorkFinder;
use Modules\Publications\Models\Publication;

/** Asks OpenAlex what a publication is about. A publication without subjects is fine, so failing is not an error. */
#[DeleteWhenMissingModels]
class FetchSubjects implements ShouldQueue
{
    use Queueable;

    private const RETRY_AFTER = [600, 7200];

    public int $tries = 3;

    public function __construct(public readonly Publication $publication) {}

    public function handle(WorkFinder $works): void
    {
        if ($this->publication->doi === null) {
            return;
        }

        try {
            $topics = array_slice($works->topics($this->publication->doi), 0, 3);
        } catch (RegistryUnavailable) {
            if (isset(self::RETRY_AFTER[$this->attempts() - 1])) {
                $this->release(self::RETRY_AFTER[$this->attempts() - 1]);
            }

            return;
        }

        if ($topics !== []) {
            $ids = SubjectArea::query()->whereIn('source_record_id', $topics)->pluck('id', 'source_record_id');
            $this->publication->subjects()->sync(collect($topics)->filter(fn (string $t) => $ids->has($t))->mapWithKeys(fn (string $t, int $i) => [$ids[$t] => ['sort_order' => $i]])->all());
            $this->publication->touch(); // tells search, which does not see changes to the list itself
        }
    }
}
