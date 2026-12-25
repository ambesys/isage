<?php

namespace Modules\Organizations\Enums;

/**
 * Per-organization representative roles — docs/NAVIGATION_AND_PERMISSIONS.md §6.
 */
enum OrgRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Editor = 'editor';
    case Viewer = 'viewer';

    public function rank(): int
    {
        return match ($this) {
            self::Owner => 4,
            self::Admin => 3,
            self::Editor => 2,
            self::Viewer => 1,
        };
    }

    public function atLeast(self $other): bool
    {
        return $this->rank() >= $other->rank();
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
