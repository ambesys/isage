<?php

namespace Modules\Publications\Events;

use Modules\Publications\Models\PublicationClaim;

/** A member changed the details they had typed, so a check that was asked for no longer fits. */
class PublicationRewritten
{
    public function __construct(public readonly PublicationClaim $claim) {}
}
