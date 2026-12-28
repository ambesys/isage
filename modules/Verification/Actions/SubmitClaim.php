<?php

namespace Modules\Verification\Actions;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Platform\Services\Audit;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Enums\ClaimType;
use Modules\Verification\Enums\RequestStatus;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationRequest;
use Modules\Verification\Services\ClaimEvents;
use Modules\Verification\Services\ClaimTargets;
use Modules\Verification\Services\EvidenceStore;
use Modules\Verification\Services\VerificationNotifier;

/**
 * A member asks staff to review documents for one specific profile item.
 */
class SubmitClaim
{
    /** Within how many days staff should decide. Members are told this number. */
    public static function reviewDays(): int
    {
        return (int) settings('attention.verification_days');
    }

    private const MIN_EXPLANATION = 30;

    public function __construct(
        private readonly ClaimTargets $targets,
        private readonly EvidenceStore $evidence,
        private readonly VerificationNotifier $notifier,
        private readonly Audit $audit,
    ) {}

    /** @param array<int, UploadedFile> $files */
    public function handle(User $user, ClaimType $type, string $targetUlid, ?string $statement, array $files): VerificationRequest
    {
        if (! in_array($type, ClaimType::documentTypes(), true)) {
            throw ValidationException::withMessages(['claim_type' => 'This kind of verification cannot be requested with documents.']);
        }

        $item = $this->targets->resolve($type, $targetUlid, $user);
        self::assertNoOpenOrApprovedClaim($item->getMorphClass(), $item->getKey(), $type);

        // Authorship is often shown best by a web page, so an explanation is enough there.
        if ($type === ClaimType::Authorship && $files === [] && mb_strlen(trim((string) $statement)) < self::MIN_EXPLANATION) {
            throw ValidationException::withMessages(['statement' => 'Tell us how we can check this, in a sentence or two, or upload a document.']);
        }
        if ($type !== ClaimType::Authorship && $files === []) {
            throw ValidationException::withMessages(['files' => 'Please upload at least one supporting document.']);
        }

        $request = DB::transaction(function () use ($user, $type, $item, $statement, $files) {
            $this->targets->lock($item);
            $request = VerificationRequest::query()->create([
                'requester_user_id' => $user->id, 'subject_type' => 'user', 'subject_id' => $user->id,
                'kind' => $type->requestKind(), 'status' => RequestStatus::Submitted, 'statement' => $statement,
                'submitted_at' => now(), 'sla_due_at' => now()->addDays(self::reviewDays()),
            ]);

            $claim = VerificationClaim::query()->create([
                'verification_request_id' => $request->id, 'claim_type' => $type, 'claimable_type' => $item->getMorphClass(),
                'claimable_id' => $item->getKey(), 'claim_summary' => $this->targets->summary($type, $item),
                'status' => ClaimStatus::Pending, 'level' => $type->level(), 'method' => 'staff_review',
            ]);

            foreach ($files as $file) {
                $this->evidence->store($claim, $file, $user->id);
            }

            ClaimEvents::record($claim, 'submitted', $user->id, ['documents' => count($files)]);
            $this->audit->record('verification.submitted', $request, ['claim' => $claim->ulid, 'type' => $type->value], $user->id);

            return $request;
        });

        $this->notifier->toRequester($request, 'Verification request received', [
            'We received your request to verify: '.$request->claims()->value('claim_summary').'.',
            'A member of staff will review it, usually within '.trans_choice('{1} one day|[2,*] :count days', self::reviewDays()).'.'.($files === [] ? '' : ' Your documents are stored encrypted and deleted after the decision.'),
        ]);

        return $request;
    }

    public static function assertNoOpenOrApprovedClaim(string $claimableType, mixed $claimableId, ClaimType $type): void
    {
        $existing = VerificationClaim::query()->where('claimable_type', $claimableType)->where('claimable_id', $claimableId)
            ->whereIn('status', [ClaimStatus::Pending, ClaimStatus::MoreInfo, ClaimStatus::Approved])->get()
            ->first(fn (VerificationClaim $c) => $c->status->isOpen() || $c->isCurrentlyApproved());

        if ($existing) {
            throw ValidationException::withMessages(['target' => $existing->status === ClaimStatus::Approved
                ? 'This item is already verified.'
                : 'There is already an open request for this item.']);
        }
    }
}
