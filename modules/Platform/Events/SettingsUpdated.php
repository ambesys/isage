<?php

namespace Modules\Platform\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired after platform settings change. Consumers (Phase 1+): audit log,
 * certificate regeneration on brand change, SEO cache invalidation.
 */
class SettingsUpdated
{
    use Dispatchable;

    /**
     * @param  array<string, array{from: mixed, to: mixed}>  $changes
     */
    public function __construct(
        public readonly array $changes,
        public readonly ?int $actorUserId,
    ) {}

    public function touchesGroup(string $group): bool
    {
        foreach (array_keys($this->changes) as $key) {
            if (str_starts_with($key, $group.'.')) {
                return true;
            }
        }

        return false;
    }
}
