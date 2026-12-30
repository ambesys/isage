<?php

namespace Modules\Profiles\Events;

use Modules\Profiles\Models\ProfileItem;

/**
 * What one entry of a member says was changed, by them or by staff ($staffId). Runs inside the transaction
 * that saves it, so a listener can refuse the change with a ValidationException.
 */
class ProfileItemChanged
{
    public function __construct(public readonly ProfileItem $item, public readonly ?int $staffId = null) {}
}
