<?php

namespace Modules\Search\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Publications\Models\PublicationClaim;
use Modules\Search\Services\SearchDocuments;
use Modules\Search\Support\EntityType;

/** A member, and the publications that can be found because this member lists them. */
class RefreshMember implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public readonly int $userId)
    {
        $this->afterCommit();
    }

    public function handle(SearchDocuments $documents): void
    {
        $documents->refresh(EntityType::PERSON, $this->userId);
        PublicationClaim::query()->where('user_id', $this->userId)->pluck('publication_id')
            ->each(fn (int $id) => $documents->refresh(EntityType::PUBLICATION, $id));
    }
}
