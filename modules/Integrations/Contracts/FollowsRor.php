<?php

namespace Modules\Integrations\Contracts;

/**
 * Work to do after each ROR sync, tagged "ror-followers". It runs after every
 * run, also when there was no new release, so a failed attempt is made good the
 * next time. Running it twice must change nothing the second time.
 */
interface FollowsRor
{
    /** @return array<string, int> what was done, for the staff summary: label => number */
    public function follow(): array;
}
