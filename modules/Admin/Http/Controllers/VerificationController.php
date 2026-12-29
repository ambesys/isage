<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Admin\Services\MemberVerifications;
use Modules\Identity\Models\User;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Membership\Models\Membership;
use Modules\Profiles\Services\ProfilePhotos;
use Modules\Publications\Models\PublicationClaim;
use Modules\Verification\Actions\ReviewClaim;
use Modules\Verification\Enums\RequestStatus;
use Modules\Verification\Models\ReasonCode;
use Modules\Verification\Models\VerificationClaim;
use Modules\Verification\Models\VerificationEvidence;
use Modules\Verification\Models\VerificationRequest;
use Modules\Verification\Services\ClaimEvents;
use Modules\Verification\Services\ConflictOfInterest;
use Modules\Verification\Services\EvidenceStore;

/**
 * /admin/verification: queue, review screen and decisions (docs §5.4).
 * Evidence is streamed only through 5-minute signed URLs tied to the
 * reviewer, every view is logged, and images are watermarked.
 */
class VerificationController
{
    public function __construct(private readonly ConflictOfInterest $coi, private readonly MemberVerifications $verifications) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $status = $request->query('status', 'open');
        $kind = $request->query('kind');
        $assigned = $request->query('assigned');
        $q = $request->query('q');
        $q = is_string($q) ? trim($q) : '';

        $matching = $this->verifications->visibleTo($user)
            ->when($status === 'open', fn ($w) => $w->whereIn('status', [RequestStatus::Submitted, RequestStatus::UnderReview, RequestStatus::MoreInfoRequested]))
            ->when($status !== 'open' && is_string($status) && RequestStatus::tryFrom($status), fn ($w) => $w->where('status', $status))
            ->when(is_string($kind) && $kind !== '', fn ($w) => $w->where('kind', $kind))
            ->when($assigned === 'me', fn ($w) => $w->where('assigned_reviewer_id', $user->id))
            ->when($assigned === 'none', fn ($w) => $w->whereNull('assigned_reviewer_id'))
            ->when($q !== '', fn ($w) => $w->whereHas('requester', fn ($m) => $m->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%')));

        // One group for each member. The member who has waited longest comes first.
        $members = $matching->clone()->select('requester_user_id')->selectRaw('min(submitted_at) as waiting_since')
            ->groupBy('requester_user_id')->orderBy('waiting_since')->orderBy('requester_user_id')->paginate(25)->withQueryString();
        $ids = $members->getCollection()->pluck('requester_user_id');
        $requests = $matching->with(['claims.events', 'reviewer'])->whereIn('requester_user_id', $ids)->oldest('submitted_at')->get()->groupBy('requester_user_id');
        $totals = $this->verifications->visibleTo($user)->whereIn('requester_user_id', $ids)->selectRaw('requester_user_id, count(*) as total')->groupBy('requester_user_id')->pluck('total', 'requester_user_id');
        $people = User::withTrashed()->whereIn('id', $ids)->get()->keyBy('id');
        $photos = ProfilePhotos::urls($ids->all());

        return Inertia::render('Admin/Verification/Index', [
            'members' => $members->through(function (VerificationRequest $m) use ($requests, $totals, $people, $photos) {
                $shown = $requests->get($m->requester_user_id, collect());

                return [
                    'ulid' => $people[$m->requester_user_id]->ulid,
                    'name' => $people[$m->requester_user_id]->name,
                    'photo' => $photos[$m->requester_user_id] ?? null,
                    'requests' => $shown->map(fn (VerificationRequest $r) => $this->verifications->row($r))->values(),
                    'others' => (int) $totals[$m->requester_user_id] - $shown->count(),
                ];
            }),
            'filters' => ['status' => $status, 'kind' => $kind, 'assigned' => $assigned, 'q' => $q],
            'kinds' => Arr::only(VerificationRequest::KINDS, ['affiliation', 'credential', 'authorship', 'organization', 'identity_link']),
        ]);
    }

    public function show(Request $request, VerificationRequest $verification): Response
    {
        $reviewer = $request->user();
        $verification->load(['claims.evidence', 'claims.reviews', 'claims.events', 'requester', 'reviewer']);
        $requester = $verification->requester;
        abort_unless($verification->isOrganization() || $reviewer->can('verification.decide_individual') || $reviewer->can('verification.view_queue_all'), 404);

        $canEvidence = ConflictOfInterest::canViewEvidence($reviewer, $verification);
        $conflict = $this->coi->reason($reviewer, $verification);

        return Inertia::render('Admin/Verification/Show', [
            'request' => [
                'ulid' => $verification->ulid,
                'title' => $verification->kindLabel().': '.$verification->claims->pluck('claim_summary')->unique()->implode(' · '),
                'kind' => $verification->kindLabel(),
                'status' => $verification->status->label(),
                'open' => $verification->status->isOpen(),
                'statement' => $verification->statement,
                'submitted_at' => $verification->submitted_at?->toFormattedDateString(),
                'sla_due_at' => $verification->sla_due_at?->toFormattedDateString(),
                'reviewer' => $verification->reviewer?->name,
                'organization' => $verification->subjectOrganization()?->only(['official_name', 'website_url', 'country_code', 'city']),
                'numbers' => $this->registryNumbers($verification),
            ],
            'member' => [
                'name' => $requester->name,
                'ulid' => $requester->ulid,
                'account_age_days' => (int) $requester->created_at->diffInDays(now()),
                'status' => $requester->status->value,
                'membership' => Membership::query()->where('user_id', $requester->id)->first()?->displayId(),
                'photo' => ProfilePhotos::urls([$requester->id])[$requester->id] ?? null,
            ],
            'verifications' => $this->verifications->of($requester, $reviewer),
            'claims' => $verification->claims->map(fn (VerificationClaim $c) => [
                'ulid' => $c->ulid,
                'type' => $c->claim_type->label(),
                'level' => $c->level,
                'summary' => $c->claim_summary,
                'status' => $c->status->value,
                'status_label' => $c->status->label(),
                'method' => $c->method,
                'scope_note' => $c->scope_note,
                'expires_at' => $c->expires_at?->toDateString(),
                'authorship' => $this->authorship($c),
                'dispute' => $c->isDisputed() ? [
                    'by' => User::query()->find($c->organizationDecision()?->actor_user_id)?->name,
                    'name_hidden' => ($c->organizationDecision()?->meta['shown_as'] ?? null) !== 'name',
                    'at' => $c->organizationDecision()?->created_at->toFormattedDateString(),
                ] : null,
                'evidence' => $c->evidence->map(fn (VerificationEvidence $e) => [
                    'ulid' => $e->ulid,
                    'type' => $e->evidence_type,
                    'name' => $canEvidence ? $e->original_name_enc : null,
                    'note' => $canEvidence ? $e->note : null,
                    'mime' => $e->mime,
                    'size_kb' => $e->size ? (int) ceil($e->size / 1024) : null,
                    'sha256' => $e->sha256,
                    'purged' => $e->purged_at !== null,
                    'viewable' => $canEvidence && $conflict === null && $e->canBeOpened(),
                    'scan' => $e->isFile() ? ($e->scan_status ?? 'none') : null,
                ])->values(),
                'reviews' => $c->reviews->map(fn ($r) => [
                    'decision' => $r->decision, 'reason_code' => $r->reason_code, 'public' => $r->public_reason,
                    'internal' => $r->internal_note, 'reviewer' => $r->reviewer_user_id, 'at' => $r->created_at->toDateTimeString(),
                ])->values(),
                'events' => $c->events->map(fn ($e) => ['event' => $e->event, 'actor' => $e->actor_user_id, 'at' => $e->created_at->toDateTimeString()])->values(),
            ]),
            'reasonCodes' => ReasonCode::query()->where('is_active', true)->orderBy('applies_to')->get(['code', 'applies_to', 'label', 'member_message']),
            'reviewers' => User::permission('verification.decide')->get(['id', 'name'])->merge(User::role('super_admin')->get(['id', 'name']))->unique('id')->values(),
            'can' => [
                'decide' => ConflictOfInterest::canDecide($reviewer, $verification) && $conflict === null,
                'revoke' => $reviewer->can('verification.revoke') && $conflict === null,
                'evidence' => $canEvidence,
            ],
            'conflict' => $conflict,
        ]);
    }

    public function assign(Request $request, VerificationRequest $verification, ReviewClaim $review): RedirectResponse
    {
        $this->authorizeDecision($request, $verification);
        $data = $request->validate(['assignee' => ['nullable', 'integer', 'exists:users,id']]);
        $assignee = isset($data['assignee']) ? User::query()->find($data['assignee']) : null;

        if ($assignee && ! ConflictOfInterest::canDecide($assignee, $verification)) {
            return back()->withErrors(['assignee' => 'This person cannot decide this kind of request.']);
        }

        $review->assign($verification, $request->user(), $assignee);

        return back()->with('success', $assignee ? 'Assigned.' : 'Unassigned.');
    }

    public function approve(Request $request, VerificationRequest $verification, ReviewClaim $review): RedirectResponse
    {
        $this->authorizeDecision($request, $verification);
        $data = $request->validate([
            'scope_note' => ['required', 'string', 'min:10', 'max:1000'],
            'expires_at' => ['nullable', 'date', 'after:today'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $review->approve($verification, $request->user(), $data['scope_note'], isset($data['expires_at']) ? Carbon::parse($data['expires_at'])->endOfDay() : null, $data['internal_note'] ?? null);

        return $this->next($request, $verification, 'Approved. The member has been notified.');
    }

    public function reject(Request $request, VerificationRequest $verification, ReviewClaim $review): RedirectResponse
    {
        $this->authorizeDecision($request, $verification);
        $data = $request->validate([
            'reason_code' => ['required', 'string', Rule::exists('verification_reason_codes', 'code')->where('applies_to', 'reject')],
            'public_reason' => ['nullable', 'string', 'max:1000'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $review->reject($verification, $request->user(), $data['reason_code'], $data['public_reason'] ?? null, $data['internal_note'] ?? null);

        return $this->next($request, $verification, 'Rejected. The reason has been sent to the member.');
    }

    public function requestInfo(Request $request, VerificationRequest $verification, ReviewClaim $review): RedirectResponse
    {
        $this->authorizeDecision($request, $verification);
        $data = $request->validate([
            'reason_code' => ['nullable', 'string', Rule::exists('verification_reason_codes', 'code')->where('applies_to', 'request_info')],
            'message' => ['required_without:reason_code', 'nullable', 'string', 'max:1000'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $review->requestInfo($verification, $request->user(), $data['reason_code'] ?? null, (string) ($data['message'] ?? ''), $data['internal_note'] ?? null);

        return back()->with('success', 'Request for more information sent.');
    }

    public function escalate(Request $request, VerificationRequest $verification, ReviewClaim $review): RedirectResponse
    {
        $this->authorizeDecision($request, $verification);
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:1000']]);
        $review->escalate($verification, $request->user(), $data['note']);

        return redirect()->route('admin.verification.index')->with('success', 'Escalated and returned to the unassigned queue.');
    }

    public function revoke(Request $request, VerificationClaim $claim, ReviewClaim $review): RedirectResponse
    {
        abort_unless($request->user()->can('verification.revoke') || ($claim->request->isOrganization() && $request->user()->can('verification.decide')), 403);
        $data = $request->validate([
            'reason_code' => ['required', 'string', Rule::exists('verification_reason_codes', 'code')->where('applies_to', 'revoke')],
            'public_reason' => ['nullable', 'string', 'max:1000'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $review->revoke($claim, $request->user(), $data['reason_code'], $data['public_reason'] ?? null, $data['internal_note'] ?? null);

        return back()->with('success', 'Verification revoked and badge removed.');
    }

    /** Logs the view, then sends the reviewer to a 5-minute signed URL bound to them. */
    public function evidence(Request $request, VerificationEvidence $evidence): RedirectResponse
    {
        $this->authorizeEvidence($request->user(), $evidence);
        ClaimEvents::record($evidence->claim, 'evidence_viewed', $request->user()->id, ['evidence' => $evidence->ulid]);

        return redirect()->to(URL::temporarySignedRoute('admin.verification.evidence.stream', now()->addMinutes(5), [
            'evidence' => $evidence->ulid, 'reviewer' => $request->user()->ulid,
        ]));
    }

    public function stream(Request $request, VerificationEvidence $evidence, EvidenceStore $store): HttpResponse
    {
        abort_unless($request->query('reviewer') === $request->user()->ulid, 403);
        $this->authorizeEvidence($request->user(), $evidence);

        $bytes = $store->read($evidence);
        if (str_starts_with((string) $evidence->mime, 'image/')) {
            $bytes = $this->watermark($bytes, $request->user()->name);
        }

        return response($bytes, 200, [
            'Content-Type' => (string) $evidence->mime,
            'Content-Disposition' => 'inline; filename="evidence-'.$evidence->ulid.'.'.($evidence->mime === 'application/pdf' ? 'pdf' : 'png').'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function reasonCodes(): Response
    {
        return Inertia::render('Admin/Verification/ReasonCodes', [
            'codes' => ReasonCode::query()->orderBy('applies_to')->orderBy('code')->get(['id', 'code', 'applies_to', 'label', 'member_message', 'is_active']),
        ]);
    }

    public function storeReasonCode(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:48', 'regex:/^[a-z0-9_]+$/', 'unique:verification_reason_codes,code'],
            'applies_to' => ['required', Rule::in(['reject', 'revoke', 'request_info'])],
            'label' => ['required', 'string', 'max:200'],
            'member_message' => ['required', 'string', 'max:1000'],
        ]);
        ReasonCode::query()->create($data + ['is_active' => true]);

        return back()->with('success', 'Reason added.');
    }

    public function updateReasonCode(Request $request, ReasonCode $reasonCode): RedirectResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:200'],
            'member_message' => ['required', 'string', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ]);
        $reasonCode->update($data);

        return back()->with('success', 'Reason updated.');
    }

    /** After a decision: the same member's next request, or the queue. */
    private function next(Request $request, VerificationRequest $done, string $message): RedirectResponse
    {
        $next = $this->verifications->nextOpen($done, $request->user());

        return $next === null
            ? redirect()->route('admin.verification.index')->with('success', $message)
            : redirect()->route('admin.verification.show', $next)->with('success', $message.' This is their next request.');
    }

    /** Permission check; conflicts of interest are reported as validation errors by ReviewClaim. */
    private function authorizeDecision(Request $request, VerificationRequest $verification): void
    {
        abort_unless(ConflictOfInterest::canDecide($request->user(), $verification), 403);
    }

    private function authorizeEvidence(User $user, VerificationEvidence $evidence): void
    {
        $verification = $evidence->claim->request;
        abort_unless(ConflictOfInterest::canViewEvidence($user, $verification), 403);
        abort_if($this->coi->reason($user, $verification) !== null, 403);
        abort_unless($evidence->canBeOpened(), 404);
    }

    private function watermark(string $bytes, string $reviewer): string
    {
        $image = @imagecreatefromstring($bytes);
        if (! $image) {
            return $bytes;
        }

        $text = 'Confidential - '.preg_replace('/[^\x20-\x7E]/', '?', $reviewer).' - '.now()->toDateTimeString();
        $color = imagecolorallocatealpha($image, 200, 0, 0, 60);
        $w = imagesx($image);
        $h = imagesy($image);
        for ($y = 20; $y < $h; $y += 120) {
            for ($x = 10; $x < $w; $x += 520) {
                imagestring($image, 5, $x, $y, $text, $color);
            }
        }

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /** @return array<int, array{label: string, value: string, url: string|null}> */
    private function registryNumbers(VerificationRequest $verification): array
    {
        $types = IdentifierTypes::organization();

        return $verification->subjectOrganization()?->identifiers()->whereIn('type', $types->exclusive())->get()
            ->map(fn (LinkedIdentifier $i) => ['label' => $types->labels()[$i->type], 'value' => $i->value, 'url' => $types->url($i->type, $i->value)])->all() ?? [];
    }

    /**
     * What staff need to compare. None of it proves anything alone: a member
     * may only have typed their ORCID iD, publishers record wrong ones, and names repeat.
     *
     * @return array<string, mixed>|null
     */
    private function authorship(VerificationClaim $claim): ?array
    {
        $entry = $claim->claimable;
        if (! $entry instanceof PublicationClaim) {
            return null;
        }

        return [
            'title' => $entry->publication->title,
            'url' => $entry->publication->link(),
            'typed' => $entry->publication->isTyped(),
            'listed_as' => $entry->author->name,
            'publisher_orcid' => $entry->author->orcid,
            'member_orcid_proven' => LinkedIdentifier::query()->where('user_id', $entry->user_id)->where('type', 'orcid')->where('status', 'verified')->exists(),
            'member_orcid' => LinkedIdentifier::query()->where('user_id', $entry->user_id)->where('type', 'orcid')->value('value'),
            'others' => PublicationClaim::query()->with('user')->where('publication_author_id', $entry->publication_author_id)->whereKeyNot($entry->id)->get()
                ->map(fn (PublicationClaim $other) => ['name' => $other->user->name, 'ulid' => $other->user->ulid, 'confirmed' => $other->status === 'confirmed']),
        ];
    }
}
