<?php

namespace Modules\Profiles\Events;

use Modules\Profiles\Models\ProfileItem;

/**
 * A member changed what one of their entries says. Runs inside the transaction
 * that saves it, so a listener can refuse the change with a ValidationException.
 */
class ProfileItemChanged
{
    public function __construct(public readonly ProfileItem $item) {}
}
