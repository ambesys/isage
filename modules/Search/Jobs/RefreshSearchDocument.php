<?php

namespace Modules\Search\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Search\Services\SearchDocuments;

class RefreshSearchDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public readonly string $type, public readonly int $id)
    {
        $this->afterCommit();
    }

    public function handle(SearchDocuments $documents): void
    {
        $documents->refresh($this->type, $this->id);
    }
}
