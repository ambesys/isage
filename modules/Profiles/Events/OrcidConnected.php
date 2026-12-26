<?php

namespace Modules\Profiles\Events;

use Modules\Profiles\Models\ProfileLink;

/** The member signed in at ORCID, so this iD is theirs. */
class OrcidConnected
{
    public function __construct(public readonly ProfileLink $link) {}
}
