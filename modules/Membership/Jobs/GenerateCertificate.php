<?php

namespace Modules\Membership\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Membership\Enums\CertificateStatus;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Models\CertificateTemplate;
use Modules\Membership\Models\Membership;
use Modules\Membership\Models\MembershipCertificate;
use Modules\Membership\Services\CertificateName;
use Modules\Membership\Services\CertificateRenderer;
use Modules\Membership\Services\MembershipNotifier;
use Modules\Platform\Services\Audit;
use RuntimeException;

/**
 * docs/MEMBERSHIP_AND_VERIFICATION_WORKFLOWS.md §3. Supersedes the previous
 * valid certificate, snapshots what is printed, renders the PDF to the
 * private disk and stores its SHA-256. A failure rolls back, leaving the
 * previous certificate valid.
 */
class GenerateCertificate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 600];

    public function __construct(public readonly int $membershipId, public readonly string $reason = 'issued', public readonly ?int $actorUserId = null) {}

    public function handle(CertificateRenderer $renderer, Audit $audit, MembershipNotifier $notifier): void
    {
        $membership = Membership::query()->with(['type', 'user.academicRoles', 'organization'])->find($this->membershipId);
        if (! $membership || $membership->status !== MembershipStatus::Active || ! $membership->membership_number) {
            return;
        }

        // Names the PDF engine cannot print wait for the member's Latin-script version.
        $name = CertificateName::forMembership($membership);
        if ($name === null) {
            return;
        }

        $template = CertificateTemplate::activeFor($membership->holder_type)
            ?? throw new RuntimeException('No active certificate template for '.$membership->holder_type->value.' memberships.');

        $certificate = DB::transaction(function () use ($membership, $template, $name, $renderer, $audit) {
            Membership::query()->whereKey($membership->id)->lockForUpdate()->first();

            $membership->certificates()->where('status', CertificateStatus::Valid)->update(['status' => CertificateStatus::Superseded]);

            $certificate = MembershipCertificate::query()->create([
                'membership_id' => $membership->id,
                'certificate_template_id' => $template->id,
                'template_version' => $template->version,
                'issued_at' => now(),
                'status' => CertificateStatus::Valid,
                'name_on_certificate' => $name,
                'category_on_certificate' => $membership->type->name,
                'roles_snapshot' => $membership->isIndividual() ? $membership->user?->academicRoles->pluck('name')->all() : null,
            ]);

            $pdf = $renderer->render($membership, $template, [
                'ulid' => $certificate->ulid, 'name' => $name, 'category' => $membership->type->name, 'issued_at' => $certificate->issued_at,
            ]);

            $path = 'certificates/'.$certificate->ulid.'.pdf';
            Storage::disk('private_documents')->put($path, $pdf);

            $certificate->forceFill(['pdf_path' => $path, 'pdf_sha256' => hash('sha256', $pdf), 'generated_at' => now()])->save();

            $audit->record('certificate.generated', $certificate, ['membership_id' => $membership->id, 'reason' => $this->reason], $this->actorUserId, $this->actorUserId ? null : 'system');

            return $certificate;
        });

        $notifier->certificateReady($membership, $certificate);
    }
}
