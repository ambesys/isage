<?php

namespace Modules\Verification\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Models\User;
use Modules\Verification\Actions\MemberClaimActions;
use Modules\Verification\Actions\RepresentativeConfirmation;
use Modules\Verification\Actions\SubmitClaim;
use Modules\Verification\Actions\WorkEmailVerification;
use Modules\Verification\Enums\ClaimStatus;
use Modules\Verification\Enums\ClaimType;
use Modules\Verification\Models\EmailCode;
use Modules\Verification\Models\ReasonCode;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationEvent;
use Modules\Verification\Models\VerificationEvidence;
use Modules\Verification\Models\VerificationRequest;
use Modules\Verification\Models\VerificationReview;
use Modules\Verification\Services\ClaimTargets;

/**
 * Member area: /app/verification. Members only ever see their own requests,
 * member-visible reasons and timeline events (no internal notes, no reviewer identity).
 */
class VerificationController
{
    /** @return array<string, array<int, string>> */
    private static function fileRules(): array
    {
        return ['files' => ['array', 'max:5'], 'files.*' => ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png']];
    }

    public function index(Request $request): Response
    {
        $requests = VerificationRequest::query()->with('claims.events')->where('requester_user_id', $request->user()->id)->latest('id')->get();

        return Inertia::render('App/Verification/Index', [
            'requests' => $requests->map(fn (VerificationRequest $r) => [
                'ulid' => $r->ulid,
                'kind' => $r->kind,
                'status' => $r->status->value,
                'submitted_at' => $r->submitted_at?->toFormattedDateString(),
                'claims' => $r->claims->map(fn (VerificationClaim $c) => [
                    'type' => $c->claim_type->label(), 'summary' => $c->claim_summary, 'status' => $c->status->value,
                    'status_label' => $c->status->label(), 'badge' => $c->isCurrentlyApproved() ? $c->badge() : null,
                ]),
            ]),
        ]);
    }

    public function create(Request $request, ClaimTargets $targets): Response
    {
        return Inertia::render('App/Verification/Create', [
            'targets' => $targets->forUser($request->user()),
            'types' => collect(ClaimType::documentTypes())->map(fn (ClaimType $t) => ['value' => $t->value, 'label' => $t->label()])->values(),
            'chosen' => ['type' => ClaimType::tryFrom($request->string('type')->value())?->value, 'target' => $request->string('target')->value()],
        ]);
    }

    public function store(Request $request, SubmitClaim $submit): RedirectResponse
    {
        $data = $request->validate([
            'claim_type' => ['required', Rule::in(array_map(fn (ClaimType $t) => $t->value, ClaimType::documentTypes()))],
            'target' => ['required', 'string', 'size:26'],
            'statement' => ['nullable', 'string', 'max:2000'],
        ] + self::fileRules());

        $verification = $submit->handle($request->user(), ClaimType::from($data['claim_type']), $data['target'], $data['statement'] ?? null, $request->file('files', []));

        return redirect()->route('app.verification.show', $verification)->with('success', 'Request submitted. We will let you know when it has been reviewed.');
    }

    public function startWorkEmail(Request $request, WorkEmailVerification $workEmail): RedirectResponse
    {
        $data = $request->validate(['target' => ['required', 'string', 'size:26'], 'email' => ['required', 'string', 'max:254']]);
        $claim = $workEmail->startForAffiliation($request->user(), $data['target'], $data['email']);
        if ($claim === null) {
            return redirect()->route('app.verification.index')->with('success', 'You are the first to use this e-mail domain here, so our staff will check it once. We will tell you when you can get your code.');
        }

        return redirect()->route('app.verification.show', $claim->request)->with('success', 'We sent a 6-digit code to that address. Enter it below within 30 minutes.');
    }

    public function startOrganizationWorkEmail(Request $request, VerificationRequest $verification, WorkEmailVerification $workEmail): RedirectResponse
    {
        $this->own($request, $verification);
        $data = $request->validate(['email' => ['required', 'string', 'max:254']]);
        $workEmail->startForOrganization($request->user(), $verification, $data['email']);

        return back()->with('success', 'We sent a 6-digit code to that address. Enter it below within 30 minutes.');
    }

    public function confirmCode(Request $request, VerificationClaim $claim, WorkEmailVerification $workEmail): RedirectResponse
    {
        $this->own($request, $claim->request);
        $data = $request->validate(['code' => ['required', 'string', 'max:10']]);
        $workEmail->confirm($request->user(), $claim, $data['code']);

        return back()->with('success', 'Address confirmed.');
    }

    public function requestConfirmation(Request $request, RepresentativeConfirmation $confirmation): RedirectResponse
    {
        $data = $request->validate(['target' => ['required', 'string', 'size:26']]);
        $claim = $confirmation->request($request->user(), $data['target']);

        return redirect()->route('app.verification.show', $claim->request)->with('success', 'We asked the organization’s representatives to confirm your affiliation.');
    }

    public function show(Request $request, VerificationRequest $verification): Response
    {
        $this->own($request, $verification);
        $verification->load(['claims.events', 'claims.reviews', 'claims.evidence']);

        return Inertia::render('App/Verification/Show', [
            'request' => [
                'ulid' => $verification->ulid,
                'kind' => $verification->kind,
                'status' => $verification->status->value,
                'open' => $verification->status->isOpen(),
                'statement' => $verification->statement,
                'submitted_at' => $verification->submitted_at?->toFormattedDateString(),
                'is_organization' => $verification->isOrganization(),
                'retention_days' => (int) settings('verification.evidence_retention_days'),
            ],
            'claims' => $verification->claims->map(fn (VerificationClaim $c) => [
                'ulid' => $c->ulid,
                'type' => $c->claim_type->value,
                'type_label' => $c->claim_type->label(),
                'summary' => $c->claim_summary,
                'status' => $c->status->value,
                'status_label' => $c->status->label(),
                'method' => $c->method,
                'scope_note' => $c->scope_note,
                'expires_at' => $c->expires_at?->toFormattedDateString(),
                'organization_decision' => $this->organizationDecision($c),
                'can_dispute' => $c->status === ClaimStatus::MoreInfo && $c->events->last()?->event === 'organization_declined',
                'awaiting_code' => EmailCode::query()->where('claim_id', $c->id)->whereNull('confirmed_at')->where('expires_at', '>', now())->exists(),
                'reasons' => $c->reviews->filter(fn (VerificationReview $r) => $r->public_reason !== null)->map(fn ($r) => [
                    'decision' => $r->decision, 'text' => $r->public_reason, 'at' => $r->created_at->toFormattedDateString(),
                ])->values(),
                'timeline' => $c->events->whereIn('event', VerificationEvent::MEMBER_VISIBLE)->map(fn (VerificationEvent $e) => [
                    'event' => str_replace('_', ' ', $e->event), 'at' => $e->created_at->toDayDateTimeString(),
                ])->values(),
                'evidence' => $c->evidence->map(fn (VerificationEvidence $e) => [
                    'type' => $e->evidence_type, 'name' => $e->original_name_enc, 'note' => $e->evidence_type === 'document' ? null : $e->note,
                    'deleted' => $e->purged_at !== null, 'added' => $e->created_at->toFormattedDateString(),
                ])->values(),
            ]),
            'reasonCodes' => ReasonCode::query()->where('is_active', true)->pluck('label', 'code'),
        ]);
    }

    public function respond(Request $request, VerificationRequest $verification, MemberClaimActions $actions): RedirectResponse
    {
        $this->own($request, $verification);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']] + self::fileRules());
        $actions->respond($verification, $request->user(), $data['note'] ?? null, $request->file('files', []));

        return back()->with('success', 'Thank you. Your information has been added to the request.');
    }

    public function withdraw(Request $request, VerificationRequest $verification, MemberClaimActions $actions): RedirectResponse
    {
        $this->own($request, $verification);
        $data = $request->validate(['purge_now' => ['required', 'boolean']]);
        $actions->withdraw($verification, $request->user(), (bool) $data['purge_now']);

        return back()->with('success', 'Request withdrawn.'.($data['purge_now'] ? ' Your documents have been deleted.' : ''));
    }

    /**
     * Who answered for the organization: the name or only the role, as that person chose.
     * Older decisions have neither, because nobody had been asked.
     *
     * @return array{confirmed: bool, by: string, at: string}|null
     */
    private function organizationDecision(VerificationClaim $claim): ?array
    {
        $decision = $claim->organizationDecision();
        if (! $decision) {
            return null;
        }

        $shownAs = $decision->meta['shown_as'] ?? null;
        $by = $shownAs === 'name' ? User::query()->find($decision->actor_user_id) : null;

        return [
            'confirmed' => $decision->event === 'organization_confirmed',
            'by' => $by && $by->status->value !== 'anonymized' ? $by->name : ($shownAs === 'role' ? 'an organization administrator' : 'a representative'),
            'at' => $decision->created_at->toFormattedDateString(),
        ];
    }

    private function own(Request $request, VerificationRequest $verification): void
    {
        abort_unless($verification->requester_user_id === $request->user()->id, 404);
    }
}
