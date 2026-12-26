<?php

namespace Modules\Profiles\Events;

use Modules\Profiles\Models\ProfileLink;

/** The iD was removed or changed, or its proof was withdrawn. */
class OrcidDisconnected
{
    public function __construct(public readonly ProfileLink $link) {}
}
