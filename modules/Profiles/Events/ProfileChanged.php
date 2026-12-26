<?php

namespace Modules\Profiles\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Something changed that is not saved through a model: subjects, interests or who sees a section. */
class ProfileChanged
{
    use Dispatchable;

    public function __construct(public readonly int $userId) {}
}
