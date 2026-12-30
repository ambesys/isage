<?php

namespace Modules\Verification\Enums;

enum RequestStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case MoreInfoRequested = 'more_info_requested';
    case Decided = 'decided';
    case Withdrawn = 'withdrawn';

    public function isOpen(): bool
    {
        return in_array($this, [self::Submitted, self::UnderReview, self::MoreInfoRequested], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Waiting for review',
            self::UnderReview => 'Under review',
            self::MoreInfoRequested => 'Waiting for the member',
            default => ucfirst($this->value),
        };
    }
}
