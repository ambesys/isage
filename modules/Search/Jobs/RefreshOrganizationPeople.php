<?php

namespace Modules\Search\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Search\Support\EntityType;

/** The name of an organization is part of what its people are found by. */
class RefreshOrganizationPeople implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public readonly int $organizationId)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        OrganizationAffiliation::query()->where('organization_id', $this->organizationId)->where('is_current', true)
            ->distinct()->pluck('user_id')->each(fn (int $id) => RefreshSearchDocument::dispatch(EntityType::PERSON, $id));
    }
}
