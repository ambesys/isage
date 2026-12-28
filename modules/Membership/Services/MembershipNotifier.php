<?php

namespace Modules\Membership\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Modules\Identity\Models\User;
use Modules\Membership\Enums\MembershipStatus;
use Modules\Membership\Models\Membership;
use Modules\Membership\Models\MembershipCertificate;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Enums\OrgRole;

class MembershipNotifier
{
    public function activated(Membership $membership): void
    {
        // A new member gets one message with everything, not one per step: those arrived in any order.
        if ($membership->isIndividual()) {
            $this->send($membership, new PlatformNotice(
                'welcome',
                'Welcome to '.brand('name'),
                [
                    'Your free membership is active. Your '.id_label().' is '.$membership->displayId().'.',
                    'Your certificate and member card are on your membership page. Anyone can check your membership at the verification page.',
                    'Next, complete your profile and choose which sections are public. Everything except your name is private until you decide otherwise.',
                ],
                'View your membership',
                $this->membershipUrl($membership),
            ));

            return;
        }

        $this->send($membership, new PlatformNotice(
            'membership_activated',
            'Membership activated',
            [
                $membership->holderName().'’s '.id_label().' is '.$membership->displayId().'.',
                'Your certificate is being prepared and will be ready shortly. Anyone can check the membership at the verification page.',
            ],
            'View membership',
            $this->membershipUrl($membership),
        ));
    }

    public function certificateReady(Membership $membership, MembershipCertificate $certificate): void
    {
        $this->send($membership, new PlatformNotice(
            'certificate_ready',
            'Your membership certificate is ready',
            ['Certificate '.$certificate->displayId().' for '.id_label().' '.$membership->displayId().' is ready to view, save or print.'],
            'View certificate',
            $this->membershipUrl($membership),
        ));
    }

    public function statusChanged(Membership $membership, MembershipStatus $from, MembershipStatus $to, ?string $reason): void
    {
        $title = match ($to) {
            MembershipStatus::Suspended => 'Membership suspended',
            MembershipStatus::Revoked => 'Membership revoked',
            MembershipStatus::Active => $from === MembershipStatus::Pending ? 'Membership activated' : 'Membership restored',
            MembershipStatus::Expired => 'Membership expired',
            MembershipStatus::Closed => 'Membership closed',
            MembershipStatus::Pending => 'Membership pending',
        };

        $lines = ['The membership with '.id_label().' '.$membership->displayId().' is now '.$to->value.'.'];
        if ($reason) {
            $lines[] = 'Reason: '.$reason;
        }
        if (in_array($to, [MembershipStatus::Suspended, MembershipStatus::Revoked], true)) {
            $lines[] = 'If you think this is a mistake, reply through the contact page to appeal.';
        }

        $this->send($membership, new PlatformNotice('account_status', $title, $lines, 'View membership', $this->membershipUrl($membership)));
    }

    /** @return Collection<int, User> */
    public function recipients(Membership $membership): Collection
    {
        if ($membership->isIndividual()) {
            return collect([$membership->user])->filter(fn ($u) => $u instanceof User && $u->status->value !== 'anonymized')->values();
        }

        return User::query()->whereIn('id', $membership->organization?->representatives()
            ->whereIn('role', [OrgRole::Owner->value, OrgRole::Admin->value])->pluck('user_id') ?? [])->get();
    }

    private function send(Membership $membership, PlatformNotice $notice): void
    {
        Notification::send($this->recipients($membership), $notice);
    }

    private function membershipUrl(Membership $membership): string
    {
        return $membership->isIndividual() ? url('/app/membership') : url('/app/org/'.$membership->organization?->ulid);
    }
}
