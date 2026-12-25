<?php

namespace Modules\Verification\Services;

use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationEvent;

class ClaimEvents
{
    /** @param array<string, mixed> $meta */
    public static function record(VerificationClaim $claim, string $event, ?int $actorUserId = null, array $meta = []): void
    {
        VerificationEvent::query()->create([
            'claim_id' => $claim->id,
            'event' => $event,
            'actor_user_id' => $actorUserId,
            'meta' => $meta === [] ? null : $meta,
        ]);
    }
}
