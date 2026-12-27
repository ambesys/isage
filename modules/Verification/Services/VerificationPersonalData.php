<?php

namespace Modules\Verification\Services;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Contracts\PersonalDataContributor;
use Modules\Verification\Actions\MemberClaimActions;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationEvent;
use Modules\Verification\Models\VerificationRequest;

/**
 * Exports the member's requests with member-visible reasons and events.
 * Internal staff notes are never exported. Evidence files are listed but not
 * included (they are encrypted and deleted after the decision).
 */
class VerificationPersonalData implements PersonalDataContributor
{
    public function __construct(private readonly EvidenceStore $store) {}

    public function key(): string
    {
        return 'verification';
    }

    public function export(int $userId): array
    {
        return ['requests' => VerificationRequest::query()->with(['claims.reviews', 'claims.events', 'claims.evidence'])
            ->where('requester_user_id', $userId)->orderBy('id')->get()
            ->map(fn (VerificationRequest $r) => [
                'id' => $r->ulid, 'kind' => $r->kind, 'status' => $r->status->value, 'statement' => $r->statement,
                'submitted_at' => $r->submitted_at?->toIso8601String(),
                'claims' => $r->claims->map(fn (VerificationClaim $c) => [
                    'type' => $c->claim_type->value, 'summary' => $c->claim_summary, 'status' => $c->status->value, 'method' => $c->method,
                    'scope_note' => $c->scope_note, 'approved_at' => $c->approved_at?->toIso8601String(), 'expires_at' => $c->expires_at?->toIso8601String(),
                    'decisions' => $c->reviews->map(fn ($rv) => ['decision' => $rv->decision, 'reason' => $rv->public_reason, 'at' => $rv->created_at->toIso8601String()])->all(),
                    'timeline' => $c->events->whereIn('event', VerificationEvent::MEMBER_VISIBLE)->map(fn ($e) => ['event' => $e->event, 'at' => $e->created_at->toIso8601String()])->values()->all(),
                    'evidence' => $c->evidence->map(fn ($e) => ['type' => $e->evidence_type, 'sha256' => $e->sha256, 'deleted' => $e->purged_at !== null])->all(),
                ])->all(),
            ])->all()];
    }

    public function files(int $userId): array
    {
        return [];
    }

    public function anonymise(int $userId): void
    {
        DB::table('verification_email_codes')->where('user_id', $userId)->delete();
        foreach (VerificationRequest::query()->where('requester_user_id', $userId)->get() as $request) {
            if ($request->status->isOpen()) {
                MemberClaimActions::close($request, 'withdrawn', null, true, $this->store);
            }

            foreach ($request->claims()->get() as $claim) {
                foreach ($claim->evidence()->whereNull('purged_at')->get() as $evidence) {
                    $this->store->purge($evidence);
                }
                $claim->evidence()->update(['note' => null, 'url' => null, 'original_name_enc' => null]);
                $claim->reviews()->update(['public_reason' => null, 'internal_note' => null]); // free text that may name the member
                $claim->forceFill(['claim_summary' => 'Removed (account deleted)', 'scope_note' => null])->save();
            }

            $request->forceFill(['statement' => null])->save();
        }
    }
}
