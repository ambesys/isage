<?php

namespace Modules\Membership\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Models\Membership;
use Modules\Membership\Services\MembershipTypes;
use Modules\Platform\Services\Audit;

/**
 * Keeps the category in step with the primary role or organization type (D3).
 * The public ID never changes, and certificates keep the category they were
 * issued with. Every change of an issued membership is audited.
 */
class SyncMembershipCategory
{
    public function __construct(private readonly MembershipTypes $types, private readonly Audit $audit) {}

    public function handle(?Membership $membership): void
    {
        if (! $membership || $membership->status === MembershipStatus::Closed) {
            return;
        }

        DB::transaction(function () use ($membership) {
            /** @var Membership $locked */
            $locked = Membership::query()->with(['type', 'user', 'organization'])->whereKey($membership->id)->lockForUpdate()->firstOrFail();
            $from = $locked->type;
            $to = $locked->isIndividual() ? $this->types->forUser($locked->user) : $this->types->forOrganization($locked->organization);
            if ($from->is($to)) {
                return;
            }

            $locked->forceFill(['membership_type_id' => $to->id])->save();
            if ($locked->public_id !== null) {
                $this->audit->record('membership.category_changed', $locked, ['from' => $from->code, 'to' => $to->code]);
            }
        });
    }
}
