<?php

namespace Modules\Organizations\Contracts;

use Modules\Identity\Models\User;
use Modules\Organizations\Models\Organization;

/**
 * What another module adds to the workspace of an organization.
 * Tagged `organization-workspace`. The user is always a representative.
 */
interface WorkspacePart
{
    public function key(): string;

    /** @return array{label: string, path: string, waiting: int}|null a tab of its own, if this role may use it */
    public function tab(Organization $organization, User $user): ?array;

    /** @return array<string, mixed>|null for the tabs Overview and Settings */
    public function data(Organization $organization, User $user): ?array;
}
