<?php

namespace Modules\Membership\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Membership\Enums\CertificateStatus;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Models\Membership;
use Modules\Membership\Models\MembershipStatusHistory;
use Modules\Membership\Services\MembershipNotifier;
use Modules\Platform\Services\Audit;

/**
 * The only way a membership changes status (transaction + history + audit +
 * member notification). Revoking or closing also revokes valid certificates;
 * /verify reads the DB, so the change is visible immediately.
 */
class ChangeMembershipStatus
{
    public function __construct(private readonly Audit $audit, private readonly MembershipNotifier $notifier) {}

    public function handle(Membership $membership, MembershipStatus $to, string $reasonCode, ?string $reasonText = null, ?int $actorUserId = null, bool $notify = true): void
    {
        $from = $membership->status;

        if (! $from->canTransitionTo($to)) {
            throw ValidationException::withMessages(['status' => "A {$from->value} membership cannot become {$to->value}."]);
        }

        if ($actorUserId !== null && in_array($to, [MembershipStatus::Suspended, MembershipStatus::Revoked], true) && trim((string) $reasonText) === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required.']);
        }

        DB::transaction(function () use ($membership, $from, $to, $reasonCode, $reasonText, $actorUserId) {
            $membership->forceFill([
                'status' => $to,
                'closed_at' => $to === MembershipStatus::Closed ? now() : $membership->closed_at,
            ])->save();

            MembershipStatusHistory::query()->create([
                'membership_id' => $membership->id, 'from_status' => $from->value, 'to_status' => $to->value,
                'reason_code' => $reasonCode, 'reason_text' => $reasonText, 'actor_user_id' => $actorUserId,
            ]);

            if (in_array($to, [MembershipStatus::Revoked, MembershipStatus::Closed], true)) {
                $membership->certificates()->where('status', CertificateStatus::Valid)->update([
                    'status' => CertificateStatus::Revoked, 'revoked_at' => now(), 'revoke_reason' => 'membership_'.$to->value,
                ]);
            }

            $this->audit->record('membership.status_changed', $membership, [
                'from' => $from->value, 'to' => $to->value, 'reason_code' => $reasonCode,
            ], $actorUserId, $actorUserId ? 'admin' : 'system');
        });

        if ($notify) {
            $this->notifier->statusChanged($membership, $from, $to, $reasonText);
        }
    }
}
