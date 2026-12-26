<?php

namespace Modules\Organizations\Ror;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Ror\RorDirectory;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\RorUpdateProposal;
use Modules\Platform\Services\Audit;

/** Carries out a person's answer to a ROR update. */
class DecideRorProposal
{
    public function __construct(
        private readonly FollowRorChanges $changes,
        private readonly RorDirectory $directory,
        private readonly Audit $audit,
    ) {}

    /** @param array<int, string> $accepted the fields to take over; the others are declined */
    public function fields(RorUpdateProposal $proposal, User $user, array $accepted): void
    {
        $this->decide($proposal, 'fields', $user, function (RorUpdateProposal $p, Organization $organization) use ($accepted, $user) {
            $take = array_intersect_key($p->changes, array_flip($accepted), RorFields::LABELS);
            $organization->update(array_map(fn (array $c) => $c['to'], $take));
            if ($take !== [] && $p->audience === 'representative' && $organization->roleOf($user) === null) {
                $this->changes->notifyRepresentatives($organization, 'Details updated for '.$organization->official_name, 'A ROR update waited too long for an answer, so our staff reviewed it and updated: '.implode(', ', array_map(fn (string $f) => strtolower(RorFields::LABELS[$f]), array_keys($take))).'. You can change these details in the workspace.');
            }

            return [$take !== [], ['accepted' => array_keys($take), 'declined' => array_keys(array_diff_key($p->changes, $take))]];
        });
    }

    /** Staff choose the successor, or keep the retired ROR ID (null). */
    public function successor(RorUpdateProposal $proposal, User $user, ?string $rorId): void
    {
        $this->decide($proposal, 'successor', $user, function (RorUpdateProposal $p, Organization $organization) use ($rorId, $user) {
            if ($rorId === null) {
                return [false, []];
            }

            if (! in_array($rorId, $p->changes['candidates'], true) || $this->directory->find($rorId)?->status !== 'active') {
                throw ValidationException::withMessages(['successor' => 'This ROR record cannot be used.']);
            }
            if (LinkedIdentifier::holderOf('ror', $rorId) !== null) {
                throw ValidationException::withMessages(['successor' => 'Another organization page already uses this ROR ID. If both describe the same institution, merge them in Admin → Organizations.']);
            }
            $this->changes->move($organization, $rorId, $user->id);

            return [true, ['to' => $rorId]];
        });
    }

    /** For moved and retired records: staff have looked at it. */
    public function acknowledge(RorUpdateProposal $proposal, User $user): void
    {
        $this->decide($proposal, $proposal->kind === 'moved' ? 'moved' : 'retired', $user, fn () => [true, []]);
    }

    /** @param callable(RorUpdateProposal, Organization): array{0: bool, 1: array<string, mixed>} $carryOut */
    private function decide(RorUpdateProposal $proposal, string $kind, User $user, callable $carryOut): void
    {
        DB::transaction(function () use ($proposal, $kind, $user, $carryOut): void {
            $locked = RorUpdateProposal::query()->whereKey($proposal->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending' || $locked->kind !== $kind) {
                throw ValidationException::withMessages(['proposal' => 'This update was already handled.']);
            }

            $organization = Organization::query()->findOrFail($locked->organization_id);
            [$accepted, $details] = $carryOut($locked, $organization);
            $locked->update(['status' => $accepted ? 'accepted' : 'declined', 'decided_by' => $user->id, 'decided_at' => now()]);
            $this->audit->record('organization.ror_update_decided', $organization, ['kind' => $kind] + $details, $user->id);
        });
    }
}
