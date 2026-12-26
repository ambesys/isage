<?php

namespace Modules\Organizations\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Organizations\Models\Organization;

/**
 * Fired inside the merge transaction. Every module that refers to an
 * organization moves its own rows, synchronously, and reports how many.
 */
class OrganizationsMerged
{
    use Dispatchable;

    /** @var array<string, int> for the audit log */
    public array $moved = [];

    public function __construct(
        public readonly Organization $kept,
        public readonly Organization $duplicate,
        public readonly int $staffId,
    ) {}
}
