<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Membership\Actions\ChangeMembershipStatus;
use Modules\Membership\Actions\SaveCertificateTemplate;
use Modules\Membership\Enums\CertificateStatus;
use Modules\Membership\Enums\HolderType;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Jobs\GenerateCertificate;
use Modules\Membership\Models\CertificateTemplate;
use Modules\Membership\Models\Membership;
use Modules\Membership\Models\MembershipCertificate;
use Modules\Membership\Models\MembershipStatusHistory;
use Modules\Membership\Services\CertificateRenderer;
use Modules\Platform\Services\Audit;
use Modules\Profiles\Services\ProfilePhotos;
use Modules\Shared\Enums\PublicIdKind;
use Modules\Shared\Support\PublicId;

class MembershipsController
{
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q'));
        $status = $request->query('status');

        $memberships = Membership::query()->with(['type', 'user', 'organization.logo'])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('public_id', 'like', strlen(PublicId::normalise($q)) >= 4 ? '%'.PublicId::normalise($q).'%' : '-') // short terms are names
                ->orWhereHas('certificates', fn ($c) => $c->where('public_id', PublicId::normalise($q)))
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$q}%"))
                ->orWhereHas('organization', fn ($o) => $o->where('official_name', 'like', "%{$q}%"))))
            ->when(is_string($status) && MembershipStatus::tryFrom($status), fn ($query) => $query->where('status', $status))
            ->latest('id')->paginate(25)->withQueryString();
        $photos = ProfilePhotos::urls($memberships->pluck('user_id')->all());

        return Inertia::render('Admin/Memberships/Index', [
            'memberships' => $memberships->through(fn (Membership $m) => [
                'ulid' => $m->ulid,
                'photo' => $m->isIndividual() ? $photos[$m->user_id] ?? null : $m->organization?->logo?->url(),
                'public_id' => $m->displayId(),
                'holder' => $m->holderName(),
                'holder_type' => $m->holder_type->value,
                'category' => $m->type->code,
                'status' => $m->status->value,
                'activated_at' => $m->activated_at?->toDateString(),
            ]),
            'filters' => ['q' => $q, 'status' => $status],
            'statuses' => array_column(MembershipStatus::cases(), 'value'),
        ]);
    }

    public function show(Request $request, Membership $membership): Response
    {
        $membership->load(['type', 'user', 'organization', 'certificates', 'history']);
        $actor = $request->user();

        return Inertia::render('Admin/Memberships/Show', [
            'membership' => [
                'ulid' => $membership->ulid,
                'public_id' => $membership->displayId(),
                'holder' => $membership->holderName(),
                'holder_type' => $membership->holder_type->value,
                'holder_ulid' => $membership->user?->ulid,
                'category' => $membership->type->name.' ('.$membership->type->code.')',
                'status' => $membership->status->value,
                'allowed_next' => array_map(fn (MembershipStatus $s) => $s->value, array_values(array_filter(
                    $membership->status->allowedNext(), fn (MembershipStatus $s) => $s !== MembershipStatus::Closed,
                ))),
                'activated_at' => $membership->activated_at?->toDateTimeString(),
                'public_name_on_verify' => $membership->public_name_on_verify,
                'verify_url' => $membership->public_id ? CertificateRenderer::verifyUrl($membership->public_id) : null,
                'is_self' => $membership->user_id === $actor->id,
            ],
            'certificates' => $membership->certificates->map(fn (MembershipCertificate $c) => [
                'ulid' => $c->ulid, 'public_id' => $c->displayId(), 'status' => $c->status->value, 'issued_at' => $c->issued_at->toDateTimeString(),
                'name' => $c->name_on_certificate, 'template_version' => $c->template_version, 'revoke_reason' => $c->revoke_reason,
            ]),
            'history' => $membership->history->map(fn (MembershipStatusHistory $h) => [
                'from' => $h->from_status, 'to' => $h->to_status, 'reason_code' => $h->reason_code, 'reason' => $h->reason_text,
                'actor' => $h->actor_user_id, 'at' => $h->created_at->toDateTimeString(),
            ]),
            'can' => [
                'lifecycle' => $actor->can('memberships.manage_lifecycle'),
                'revoke_certificate' => $actor->can('memberships.revoke_certificate'),
            ],
        ]);
    }

    public function updateStatus(Request $request, Membership $membership, ChangeMembershipStatus $change): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([MembershipStatus::Active->value, MembershipStatus::Suspended->value, MembershipStatus::Revoked->value, MembershipStatus::Expired->value])],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        if ($membership->user_id === $request->user()->id) {
            throw ValidationException::withMessages(['status' => 'You cannot change your own membership.']);
        }

        $change->handle($membership, MembershipStatus::from($data['status']), 'staff_decision', $data['reason'], $request->user()->id);

        return back()->with('success', 'Membership status updated. The member has been notified.');
    }

    public function regenerate(Request $request, Membership $membership): RedirectResponse
    {
        abort_unless($membership->status === MembershipStatus::Active, 404);
        $replace = $request->boolean('replace');
        GenerateCertificate::dispatch($membership->id, 'staff_request', $request->user()->id, $replace);

        return back()->with('success', $replace ? 'A replacement certificate has been queued.' : 'The certificate is being rebuilt with the same ID.');
    }

    public function revokeCertificate(Request $request, MembershipCertificate $certificate, Audit $audit): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        abort_unless($certificate->status === CertificateStatus::Valid, 404);

        if ($certificate->membership->user_id === $request->user()->id) {
            throw ValidationException::withMessages(['reason' => 'You cannot revoke your own certificate.']);
        }

        $certificate->forceFill(['status' => CertificateStatus::Revoked, 'revoked_at' => now(), 'revoke_reason' => $data['reason']])->save();
        $audit->record('certificate.revoked', $certificate, ['membership_id' => $certificate->membership_id], $request->user()->id, 'admin');

        return back()->with('success', 'Certificate revoked. Scanning it now shows "revoked".');
    }

    public function templates(): Response
    {
        return Inertia::render('Admin/Memberships/Templates', [
            'templates' => CertificateTemplate::query()->orderBy('holder_type')->latest('id')->get()->map(fn (CertificateTemplate $t) => [
                'ulid' => $t->ulid, 'name' => $t->name, 'holder_type' => $t->holder_type->value, 'version' => $t->version,
                'is_active' => $t->is_active, 'body_text' => $t->body_text, 'disclaimer_text' => $t->disclaimer_text,
            ]),
            'placeholders' => CertificateTemplate::PLACEHOLDERS,
        ]);
    }

    public function updateTemplate(Request $request, CertificateTemplate $template, SaveCertificateTemplate $save): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'body_text' => ['required', 'string', 'max:2000'],
            'disclaimer_text' => ['required', 'string', 'max:2000'],
        ]);

        $save->update($template, $data, $request->user()->id);

        return back()->with('success', 'Template saved as version '.$template->version.'. Members can request a certificate with the new design.');
    }

    public function activateTemplate(Request $request, CertificateTemplate $template, SaveCertificateTemplate $save): RedirectResponse
    {
        $save->activate($template, $request->user()->id);

        return back()->with('success', 'Template activated.');
    }

    public function previewTemplate(CertificateTemplate $template, CertificateRenderer $renderer): HttpResponse
    {
        $sample = new Membership(['holder_type' => $template->holder_type, 'status' => MembershipStatus::Active, 'display_name_snapshot' => 'Sample Name']);
        // All zeros is never a valid ID, so a preview cannot pass as a real certificate.
        $sample->public_id = str_repeat('0', ($template->holder_type === HolderType::Individual ? PublicIdKind::Person : PublicIdKind::Organization)->length());

        $pdf = $renderer->render($sample, $template, ['public_id' => str_repeat('0', PublicIdKind::Credential->length()), 'name' => 'Sample Name', 'category' => 'Sample category', 'issued_at' => now()]);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="certificate-preview.pdf"', 'Cache-Control' => 'no-store']);
    }
}
