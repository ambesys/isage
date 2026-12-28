<?php

namespace Modules\Identity\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Identity\Models\NameChange;

/** Staff approved or declined a new name. Sent inside the transaction that saves it. */
class NameChangeDecided
{
    use Dispatchable;

    public function __construct(public readonly NameChange $change) {}

    public function approved(): bool
    {
        return $this->change->status === 'approved';
    }
}
