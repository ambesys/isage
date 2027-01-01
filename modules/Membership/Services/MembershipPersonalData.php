<?php

namespace Modules\Membership\Services;

use Illuminate\Support\Facades\Storage;
use Modules\Membership\Actions\ChangeMembershipStatus;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Models\Membership;
use Modules\Membership\Models\MembershipCertificate;
use Modules\Membership\Models\Supporter;
use Modules\Membership\Models\SupporterPayment;
use Modules\Shared\Contracts\PersonalDataContributor;

class MembershipPersonalData implements PersonalDataContributor
{
    public function __construct(private readonly ChangeMembershipStatus $status, private readonly LatestCertificate $latest) {}

    public function key(): string
    {
        return 'membership';
    }

    public function export(int $userId): array
    {
        $supporter = Supporter::query()->with('payments')->firstWhere('user_id', $userId);
        $support = $supporter ? ['supporter' => [
            'discount_code' => $supporter->displayCode(),
            'code_first_checked_at' => $supporter->first_checked_at?->toIso8601String(),
            'payments' => $supporter->payments->map(fn (SupporterPayment $p) => $p->only(['plan', 'reference', 'status', 'reason']) + ['from' => $p->starts_on?->toDateString(), 'until' => $p->ends_on?->toDateString()])->all(),
        ]] : [];
        $membership = Membership::query()->with(['type', 'history', 'certificates'])->where('user_id', $userId)->first();
        if (! $membership) {
            return $support;
        }

        return $support + [
            'public_id' => $membership->displayId(),
            'category' => $membership->type->name,
            'status' => $membership->status->value,
            'activated_at' => $membership->activated_at?->toIso8601String(),
            'show_name_on_verification_page' => $membership->public_name_on_verify,
            'show_checked_title' => $membership->show_title,
            'certificate_name_latin' => $membership->certificate_name_latin,
            'linkedin_reminder' => [
                'times_shown' => $membership->linkedin_reminders,
                'last_shown_at' => $membership->linkedin_reminded_at?->toIso8601String(),
                'ended_at' => $membership->linkedin_reminder_ended_at?->toIso8601String(),
            ],
            'post_reminder' => [
                'times_shown' => $membership->post_reminders,
                'last_shown_at' => $membership->post_reminded_at?->toIso8601String(),
                'ended_at' => $membership->post_reminder_ended_at?->toIso8601String(),
            ],
            'status_history' => $membership->history->map(fn ($h) => [
                'from' => $h->from_status, 'to' => $h->to_status, 'reason' => $h->reason_code, 'at' => $h->created_at->toIso8601String(),
            ])->all(),
            'certificates' => $membership->certificates->map(fn (MembershipCertificate $c) => [
                'id' => $c->displayId(), 'status' => $c->status->value, 'issued_at' => $c->issued_at->toIso8601String(),
                'name_on_certificate' => $c->name_on_certificate, 'category' => $c->category_on_certificate, 'sha256' => $c->pdf_sha256,
            ])->all(),
        ];
    }

    public function files(int $userId): array
    {
        $membership = Membership::query()->where('user_id', $userId)->first();

        return $membership?->certificates()->whereNotNull('pdf_path')->get()
            ->map(fn (MembershipCertificate $c) => $this->latest->open($c))
            ->mapWithKeys(fn (MembershipCertificate $c) => ["certificates/{$c->public_id}.pdf" => ['private_documents', (string) $c->pdf_path]])
            ->all() ?? [];
    }

    /** Closes the membership but keeps the public ID reserved forever. */
    public function anonymise(int $userId): void
    {
        Supporter::query()->where('user_id', $userId)->first()?->delete(); // with its payments
        $membership = Membership::query()->where('user_id', $userId)->first();
        if (! $membership) {
            return;
        }

        if ($membership->status !== MembershipStatus::Closed) {
            $this->status->handle($membership, MembershipStatus::Closed, 'account_deleted', null, null, notify: false);
        }

        foreach ($membership->certificates()->get() as $certificate) {
            if ($certificate->pdf_path) {
                Storage::disk('private_documents')->delete($certificate->pdf_path);
            }
            $certificate->forceFill(['pdf_path' => null, 'name_on_certificate' => 'Former member', 'roles_snapshot' => null])->save();
        }

        $membership->forceFill(['display_name_snapshot' => null, 'certificate_name_latin' => null, 'public_name_on_verify' => false, 'linkedin_reminders' => 0, 'linkedin_reminded_at' => null, 'linkedin_reminder_ended_at' => null, 'post_reminders' => 0, 'post_reminded_at' => null, 'post_reminder_ended_at' => null])->save();
    }
}
