<?php

namespace Modules\Identity\Enums;

enum AccountStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Deactivated = 'deactivated';
    case PendingDeletion = 'pending_deletion';
    case Anonymized = 'anonymized';

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }
}
