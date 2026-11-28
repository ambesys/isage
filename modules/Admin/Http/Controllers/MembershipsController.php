<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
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
use Modules\Membership\Models\MembershipNumberFormat;
use Modules\Membership\Models\MembershipStatusHistory;
use Modules\Membership\Services\CertificateRenderer;
use Modules\Membership\Services\NumberFormats;
use Modules\Platform\Services\Audit;

class MembershipsController
{
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q'));
        $status = $request->query('status');

        $memberships = Membership::query()->with(['type', 'user', 'organization'])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('membership_number', 'like', '%'.strtoupper($q).'%')
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$q}%"))
                ->orWhereHas('organization', fn ($o) => $o->where('official_name', 'like', "%{$q}%"))))
            ->when(is_string($status) && MembershipStatus::tryFrom($status), fn ($query) => $query->where('status', $status))
            ->latest('id')->paginate(25)->withQueryString()
            ->through(fn (Membership $m) => [
                'ulid' => $m->ulid,
                'number' => $m->membership_number,
                'holder' => $m->holderName(),
                'holder_type' => $m->holder_type->value,
                'category' => $m->type->code,
                'status' => $m->status->value,
                'activated_at' => $m->activated_at?->toDateString(),
            ]);

        return Inertia::render('Admin/Memberships/Index', [
            'memberships' => $memberships,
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
                'number' => $membership->membership_number,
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
                'verify_url' => $membership->membership_number ? CertificateRenderer::verifyUrl($membership->membership_number) : null,
                'is_self' => $membership->user_id === $actor->id,
            ],
            'certificates' => $membership->certificates->map(fn (MembershipCertificate $c) => [
                'ulid' => $c->ulid, 'status' => $c->status->value, 'issued_at' => $c->issued_at->toDateTimeString(),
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
        GenerateCertificate::dispatch($membership->id, 'staff_request', $request->user()->id);

        return back()->with('success', 'A new certificate has been queued.');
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

    public function formats(NumberFormats $formats): Response
    {
        $current = $formats->current();

        return Inertia::render('Admin/Memberships/Formats', [
            'current' => ['prefix' => $current->prefix, 'pattern' => $current->pattern, 'scope' => $current->sequence_scope,
                'example' => NumberFormats::format($current->pattern, $current->prefix, 'RS', (int) now()->format('Y'), 123)],
            'history' => MembershipNumberFormat::query()->latest('id')->get()->map(fn (MembershipNumberFormat $f) => [
                'prefix' => $f->prefix, 'pattern' => $f->pattern, 'scope' => $f->sequence_scope,
                'effective_from' => $f->effective_from->toDateString(), 'current' => $f->is_current,
            ]),
            'scopes' => NumberFormats::SCOPES,
        ]);
    }

    public function updateFormat(Request $request, NumberFormats $formats, Audit $audit): RedirectResponse
    {
        $data = $request->validate([
            'pattern' => ['required', 'string', 'max:64'],
            'scope' => ['required', Rule::in(NumberFormats::SCOPES)],
        ]);

        if ($error = NumberFormats::validatePattern($data['pattern'], $data['scope'])) {
            throw ValidationException::withMessages(['pattern' => $error]);
        }

        DB::transaction(function () use ($formats, $data, $request, $audit) {
            $format = $formats->createVersion((string) settings('membership.prefix'), $data['pattern'], $data['scope'], $request->user()->id);
            $audit->record('membership.format_changed', $format, ['pattern' => $data['pattern'], 'scope' => $data['scope']], $request->user()->id, 'admin');
        });

        return back()->with('success', 'New number format saved. It applies to memberships issued from now on.');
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
        $sample->membership_number = settings('membership.prefix').'-'.($template->holder_type === HolderType::Individual ? 'RS' : 'UN').'-'.now()->format('Y').'-000000';

        $pdf = $renderer->render($sample, $template, ['ulid' => str_repeat('0', 26), 'name' => 'Sample Name', 'category' => 'Sample category', 'issued_at' => now()]);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="certificate-preview.pdf"', 'Cache-Control' => 'no-store']);
    }
}
