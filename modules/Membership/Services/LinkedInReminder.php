<?php

namespace Modules\Membership\Services;

use Modules\Membership\Models\Membership;

/** The popup on Home that suggests adding the membership to LinkedIn: a few times, far apart, and never again once the member says so. */
class LinkedInReminder
{
    public const MAX = 3;

    public const DAYS_BETWEEN = 14;

    public function due(Membership $membership): bool
    {
        return $membership->linkedin_reminder_ended_at === null
            && $membership->linkedin_reminders < self::MAX
            && ($membership->linkedin_reminded_at === null || $membership->linkedin_reminded_at->lte(now()->subDays(self::DAYS_BETWEEN)));
    }

    /** Two open tabs count once. */
    public function shown(Membership $membership): void
    {
        if ($this->due($membership)) {
            $membership->forceFill(['linkedin_reminders' => $membership->linkedin_reminders + 1, 'linkedin_reminded_at' => now()])->save();
        }
    }

    /** The member added it, or does not want to be asked. We do not store which. */
    public function end(Membership $membership): void
    {
        if ($membership->linkedin_reminder_ended_at === null) {
            $membership->forceFill(['linkedin_reminder_ended_at' => now()])->save();
        }
    }
}
