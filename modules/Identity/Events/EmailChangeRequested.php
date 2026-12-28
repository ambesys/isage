<?php

namespace Modules\Identity\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Identity\Actions\ChangeEmail;
use Modules\Identity\Models\EmailChange;

/** @see ChangeEmail */
class EmailChangeRequested
{
    use Dispatchable;

    /** @param bool $taken another account already has the new address: its owner is told, and the change cannot be confirmed */
    public function __construct(public readonly EmailChange $change, public readonly bool $taken) {}
}
