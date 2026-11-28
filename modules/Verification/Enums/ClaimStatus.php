<?php

namespace Modules\Verification\Enums;

enum ClaimStatus: string
{
    case Pending = 'pending';
    case MoreInfo = 'more_info';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Revoked = 'revoked';
    case Expired = 'expired';
    case Withdrawn = 'withdrawn';

    public function isOpen(): bool
    {
        return in_array($this, [self::Pending, self::MoreInfo], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Awaiting review',
            self::MoreInfo => 'More information requested',
            default => ucfirst($this->value),
        };
    }
}
