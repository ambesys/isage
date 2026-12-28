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
use Modules\Platform\Services\PublicIdAllocator;
use Modules\Shared\Enums\PublicIdKind;
use RuntimeException;

/**
 * docs/MEMBERSHIP_AND_VERIFICATION_WORKFLOWS.md §3. Three cases:
 * - no valid certificate: issues one with a new credential ID;
 * - rebuild (default): new PDF for the valid certificate. The ID, issue date
 *   and printed category stay, so QR codes already in use keep working;
 * - replace: a new certificate with a new ID; the old one becomes "replaced".
 * Each PDF gets its own file, so a failure leaves the previous one untouched.
 */
class GenerateCertificate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Someone opened a certificate that was out of date: nothing to do if another request was faster. */
    public const OPENED = 'opened_out_of_date';

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 600];

    public function __construct(
        public readonly int $membershipId,
        public readonly string $reason = 'issued',
        public readonly ?int $actorUserId = null,
        public readonly bool $replace = false,
    ) {}

    public function handle(CertificateRenderer $renderer, Audit $audit, MembershipNotifier $notifier, PublicIdAllocator $ids): void
    {
        $membership = Membership::query()->with(['type', 'user.academicRoles', 'organization'])->find($this->membershipId);
        if (! $membership || $membership->status !== MembershipStatus::Active || ! $membership->public_id) {
            return;
        }

        // Names the PDF engine cannot print wait for the member's Latin-script version.
        $name = CertificateName::forMembership($membership);
        if ($name === null) {
            return;
        }

        $template = CertificateTemplate::activeFor($membership->holder_type)
            ?? throw new RuntimeException('No active certificate template for '.$membership->holder_type->value.' memberships.');

        $oldPath = null;
        $certificate = DB::transaction(function () use ($membership, $template, $name, $renderer, $audit, $ids, &$oldPath) {
            Membership::query()->whereKey($membership->id)->lockForUpdate()->first();
            $current = $membership->certificates()->where('status', CertificateStatus::Valid)->first();

            if ($this->reason === self::OPENED && (! $current || $current->design_hash === $renderer->designHash($membership, $template, $current->printed($name)))) {
                return null;
            }

            if ($current && ! $this->replace) {
                $action = 'certificate.rebuilt';
                $certificate = $current;
                $oldPath = $current->pdf_path;
                $certificate->forceFill([
                    'certificate_template_id' => $template->id,
                    'template_version' => $template->version,
                    'revision' => $current->revision + 1,
                    'name_on_certificate' => $name,
                ])->save();
            } else {
                $action = $current ? 'certificate.replaced' : 'certificate.generated';
                $current?->forceFill(['status' => CertificateStatus::Superseded])->save();
                $certificate = MembershipCertificate::query()->create([
                    'public_id' => $ids->allocate(PublicIdKind::Credential),
                    'membership_id' => $membership->id,
                    'certificate_template_id' => $template->id,
                    'template_version' => $template->version,
                    'revision' => 1,
                    'issued_at' => now(),
                    'status' => CertificateStatus::Valid,
                    'name_on_certificate' => $name,
                    'category_on_certificate' => $membership->type->name,
                    'roles_snapshot' => $membership->isIndividual() ? $membership->user?->academicRoles->pluck('name')->all() : null,
                ]);
            }

            $pdf = $renderer->render($membership, $template, $certificate->printed($name));

            $path = "certificates/{$certificate->ulid}-{$certificate->revision}.pdf";
            Storage::disk('private_documents')->put($path, $pdf);

            $certificate->forceFill(['pdf_path' => $path, 'pdf_sha256' => hash('sha256', $pdf),
                'design_hash' => $renderer->designHash($membership, $template, $certificate->printed($name)), 'generated_at' => now()])->save();

            $audit->record($action, $certificate, ['membership_id' => $membership->id, 'reason' => $this->reason], $this->actorUserId, $this->actorUserId ? null : 'system');

            return $certificate;
        }, attempts: 3);

        if (! $certificate) {
            return;
        }

        if ($oldPath && $oldPath !== $certificate->pdf_path) {
            Storage::disk('private_documents')->delete($oldPath);
        }

        // A new PDF of a certificate the member already has is not news.
        // Neither is the first certificate of a new member: the welcome message covers it.
        if ($certificate->revision === 1 && ! ($membership->isIndividual() && $this->reason === 'issued')) {
            $notifier->certificateReady($membership, $certificate);
        }
    }
}
