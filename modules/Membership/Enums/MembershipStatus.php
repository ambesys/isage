<?php

namespace Modules\Membership\Enums;

/**
 * Lifecycle — docs/MEMBERSHIP_AND_VERIFICATION_WORKFLOWS.md §2.
 */
enum MembershipStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';
    case Revoked = 'revoked';
    case Expired = 'expired';
    case Closed = 'closed';

    /** @return array<int, self> */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Pending => [self::Active, self::Closed],
            self::Active => [self::Suspended, self::Revoked, self::Expired, self::Closed],
            self::Suspended => [self::Active, self::Revoked, self::Closed],
            self::Expired => [self::Active, self::Closed],
            self::Revoked => [self::Closed],
            self::Closed => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedNext(), true);
    }

    /** Label shown on /verify. */
    public function publicLabel(): string
    {
        return match ($this) {
            self::Active => 'Valid',
            self::Pending, self::Suspended => 'Inactive',
            self::Expired => 'Expired',
            self::Revoked => 'Revoked',
            self::Closed => 'Closed',
        };
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
