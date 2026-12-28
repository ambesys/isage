<?php

namespace Modules\Verification\Actions;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Organizations\Models\OrganizationClaim;
use Modules\Platform\Services\Audit;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Enums\RequestStatus;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationRequest;
use Modules\Verification\Services\ClaimEvents;
use Modules\Verification\Services\EvidenceStore;
use Modules\Verification\Services\VerificationNotifier;

/**
 * What a member can do with their own request: add evidence when more
 * information is requested, or withdraw (optionally deleting documents now).
 */
class MemberClaimActions
{
    public function __construct(private readonly EvidenceStore $evidence, private readonly Audit $audit, private readonly VerificationNotifier $notifier) {}

    /**
     * Adds documents or a note to an open request. When staff asked for more
     * information, this also sends the request back to review. After an
     * organization declined, it is a dispute, and the organization is told.
     *
     * @param  array<int, UploadedFile>  $files
     */
    public function respond(VerificationRequest $request, User $user, ?string $note, array $files): void
    {
        if (! $request->status->isOpen()) {
            throw ValidationException::withMessages(['files' => 'This request is closed.']);
        }

        if ($files === [] && trim((string) $note) === '') {
            throw ValidationException::withMessages(['files' => 'Add a document or a note.']);
        }

        $wasWaiting = $request->status === RequestStatus::MoreInfoRequested;

        /** @var array<int, VerificationClaim> $disputed */
        $disputed = [];

        DB::transaction(function () use ($request, $user, $note, $files, $wasWaiting, &$disputed) {
            foreach ($request->claims()->get()->filter(fn (VerificationClaim $c) => $c->status->isOpen()) as $claim) {
                foreach ($files as $file) {
                    $this->evidence->store($claim, $file, $user->id);
                }
                if (trim((string) $note) !== '') {
                    $claim->evidence()->create(['evidence_type' => 'official_url', 'note' => $note, 'uploaded_by' => $user->id]);
                }
                $claim->forceFill(['status' => ClaimStatus::Pending])->save();
                $isDispute = $wasWaiting && $claim->events()->reorder('id', 'desc')->value('event') === 'organization_declined';
                if ($isDispute) {
                    $disputed[] = $claim;
                }
                ClaimEvents::record($claim, $isDispute ? 'disputed' : ($wasWaiting ? 'member_responded' : 'evidence_added'), $user->id, ['documents' => count($files)]);
            }

            if (! $wasWaiting) {
                return;
            }

            $request->forceFill([
                'status' => $request->assigned_reviewer_id ? RequestStatus::UnderReview : RequestStatus::Submitted,
                'sla_due_at' => now()->addDays(SubmitClaim::reviewDays()), // SLA clock resets
            ])->save();
        });

        foreach ($disputed as $claim) {
            $this->notifier->toRepresentatives($claim, 'A member disputes a declined affiliation', [
                $user->name.' disputes that you declined: '.$claim->claim_summary.'.',
                'Our staff will check it and decide. You do not need to do anything. We will tell you the result.',
            ]);
        }
    }

    public function withdraw(VerificationRequest $request, User $user, bool $purgeNow): void
    {
        if (! $request->status->isOpen()) {
            throw ValidationException::withMessages(['request' => 'Only open requests can be withdrawn.']);
        }

        self::close($request, 'withdrawn', $user->id, $purgeNow, $this->evidence);
        $this->audit->record('verification.withdrawn', $request, ['purge_now' => $purgeNow], $user->id);
    }

    /** Shared by member withdrawal and the automatic timeout. */
    public static function close(VerificationRequest $request, string $event, ?int $actorId, bool $purgeNow, EvidenceStore $store): void
    {
        $purgeAfter = now()->addDays((int) settings('verification.evidence_retention_days'))->toDateString();

        DB::transaction(function () use ($request, $event, $actorId, $purgeNow, $purgeAfter, $store) {
            /** @var VerificationClaim $claim */
            foreach ($request->claims()->get() as $claim) {
                if ($claim->status->isOpen()) {
                    $claim->forceFill(['status' => ClaimStatus::Withdrawn, 'decided_at' => now()])->save();
                    ClaimEvents::record($claim, $event, $actorId);
                }

                foreach ($claim->evidence()->whereNull('purged_at')->get() as $evidence) {
                    $purgeNow ? $store->purge($evidence) : $evidence->forceFill(['purge_after' => $purgeAfter])->save();
                }
            }

            $request->forceFill(['status' => RequestStatus::Withdrawn])->save();
            // Otherwise the member could never ask for this page again.
            OrganizationClaim::query()->where('verification_request_id', $request->id)->where('status', 'submitted')->update(['status' => 'withdrawn', 'decided_at' => now()]);
        });
    }
}
