<?php

namespace Modules\Membership\Services;

use Illuminate\Support\Carbon;
use Modules\Membership\Models\Membership;

/**
 * The popups on Home: add the certificate to LinkedIn, and share a post. Each comes a few times, far apart,
 * and never again once the member says so. They never come on the same visit unless the member has just done the first.
 */
class SharePrompts
{
    public const LINKEDIN = 'linkedin';

    public const POST = 'post';

    public const KINDS = [self::LINKEDIN, self::POST];

    public const MAX = 3;

    public const DAYS_BETWEEN = 14;

    /** Between one kind and the other. */
    public const DAYS_APART = 3;

    /** The one to show now, if any. */
    public function due(Membership $membership): ?string
    {
        foreach (self::KINDS as $kind) {
            $others = array_diff(self::KINDS, [$kind]);
            if ($this->open($membership, $kind) && $this->before($membership, $kind, self::DAYS_BETWEEN)
                && collect($others)->every(fn (string $other) => $this->before($membership, $other, self::DAYS_APART))) {
                return $kind;
            }
        }

        return null;
    }

    /** The member may still be asked. */
    public function open(Membership $membership, string $kind): bool
    {
        return $membership->getAttribute("{$kind}_reminder_ended_at") === null && $membership->getAttribute("{$kind}_reminders") < self::MAX;
    }

    /** Two open tabs count once. */
    public function shown(Membership $membership, string $kind): void
    {
        if ($this->open($membership, $kind) && $this->before($membership, $kind, self::DAYS_BETWEEN)) {
            $membership->forceFill(["{$kind}_reminders" => $membership->getAttribute("{$kind}_reminders") + 1, "{$kind}_reminded_at" => now()])->save();
        }
    }

    /** The member did it, or does not want to be asked. We do not store which. */
    public function end(Membership $membership, string $kind): void
    {
        if ($membership->getAttribute("{$kind}_reminder_ended_at") === null) {
            $membership->forceFill(["{$kind}_reminder_ended_at" => now()])->save();
        }
    }

    private function before(Membership $membership, string $kind, int $days): bool
    {
        /** @var Carbon|null $last */
        $last = $membership->getAttribute("{$kind}_reminded_at");

        return $last === null || $last->lte(now()->subDays($days));
    }
}
