<?php

namespace Modules\Profiles\Listeners;

use Modules\Identity\Events\EmailChangeUndone;
use Modules\Profiles\Actions\OrcidConnection;
use Modules\Profiles\Models\ProfileLink;

/** While an account is secured, nobody keeps a way in. The iD stays on the profile as self-reported. */
class EndOrcidSignIn
{
    public function __construct(private readonly OrcidConnection $orcid) {}

    public function handle(EmailChangeUndone $event): void
    {
        if (ProfileLink::query()->where('user_id', $event->user->id)->where('type', 'orcid')->where('status', 'verified')->exists()) {
            $this->orcid->disconnect($event->user, keep: true);
        }
    }
}
