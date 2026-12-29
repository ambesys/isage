<?php

namespace Modules\Admin\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Identity\Models\User;
use Modules\Verification\Enums\RequestStatus;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationRequest;

/**
 * All verification requests of one member, for the queue, the review page and
 * the member's page. One member often has several: an affiliation, a degree, two organizations.
 */
class MemberVerifications
{
    /**
     * Requests this staff member may see. Organization staff see organization requests only.
     *
     * @return Builder<VerificationRequest>
     */
    public function visibleTo(User $staff): Builder
    {
        return VerificationRequest::query()->whereNot('status', RequestStatus::Draft)
            ->when(! $staff->can('verification.decide_individual') && ! $staff->can('verification.view_queue_all'), fn ($q) => $q->where('kind', 'organization'));
    }

    /** @return Collection<int, array<string, mixed>> open requests first, then the newest */
    public function of(User $member, User $staff): Collection
    {
        return $this->visibleTo($staff)->with(['claims.events', 'reviewer'])->where('requester_user_id', $member->id)->latest('id')->limit(100)->get()
            ->sortByDesc(fn (VerificationRequest $r) => $r->status->isOpen())->values()->toBase()
            ->map(fn (VerificationRequest $r) => $this->row($r));
    }

    /** The member's request that has waited longest. */
    public function nextOpen(VerificationRequest $after, User $staff): ?VerificationRequest
    {
        return $this->visibleTo($staff)->where('requester_user_id', $after->requester_user_id)->whereKeyNot($after->id)
            ->whereIn('status', [RequestStatus::Submitted, RequestStatus::UnderReview])->oldest('submitted_at')->first();
    }

    /** @return array<string, mixed> */
    public function row(VerificationRequest $request): array
    {
        $open = $request->status->isOpen();

        return [
            'ulid' => $request->ulid,
            'kind' => $request->kindLabel(),
            'summary' => $request->claims->pluck('claim_summary')->unique()->implode(' · '),
            'types' => $request->claims->map(fn (VerificationClaim $c) => $c->claim_type->label())->unique()->values()->all(),
            'open' => $open,
            // A decided request says how it ended, and whether that is still so.
            'status' => $request->status === RequestStatus::Decided ? $request->claims->map(fn (VerificationClaim $c) => $c->status->label())->unique()->implode(', ') : $request->status->label(),
            'good' => $request->claims->isNotEmpty() && $request->claims->every(fn (VerificationClaim $c) => $c->isCurrentlyApproved()),
            'submitted' => $request->submitted_at?->toFormattedDateString(),
            'age_days' => (int) $request->submitted_at?->diffInDays(now()),
            'overdue' => $open && (bool) $request->sla_due_at?->isPast(),
            'disputed' => $request->claims->contains(fn (VerificationClaim $c) => $c->isDisputed()),
            'reviewer' => $request->reviewer?->name,
        ];
    }
}
