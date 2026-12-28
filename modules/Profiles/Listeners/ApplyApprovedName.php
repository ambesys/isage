<?php

namespace Modules\Profiles\Listeners;

use Modules\Identity\Events\NameChangeDecided;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfileCompleteness;

/** Runs in the same transaction, so that the account and the profile never show different names. */
class ApplyApprovedName
{
    public function __construct(private readonly ProfileCompleteness $completeness) {}

    public function handle(NameChangeDecided $event): void
    {
        $profile = $event->approved() ? IndividualProfile::query()->where('user_id', $event->change->user_id)->first() : null;
        if ($profile === null) {
            return;
        }
        $profile->update(['given_name' => $event->change->given_name, 'family_name' => $event->change->family_name, 'display_name' => $event->change->fullName()]);
        $this->completeness->refresh($profile);
    }
}
