<?php

namespace Modules\Organizations\Services;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\User;
use Modules\Organizations\Models\OrganizationClaim;
use Modules\Organizations\Models\OrganizationInvitation;
use Modules\Organizations\Models\OrganizationMember;
use Modules\Organizations\Models\PartnerOffer;
use Modules\Shared\Contracts\PersonalDataContributor;

class OrganizationsPersonalData implements PersonalDataContributor
{
    public function key(): string
    {
        return 'organizations';
    }

    public function export(int $userId): array
    {
        return [
            'representative_roles' => OrganizationMember::query()->with('organization')->where('user_id', $userId)->get()
                ->map(fn (OrganizationMember $m) => ['organization' => $m->organization->official_name, 'role' => $m->role, 'since' => $m->created_at?->toIso8601String()])->all(),
            'claims' => OrganizationClaim::query()->with('organization')->where('claimant_user_id', $userId)->get()
                ->map(fn (OrganizationClaim $c) => [
                    'organization' => $c->organization->official_name, 'position' => $c->claimant_position, 'work_email' => $c->claimant_work_email,
                    'statement' => $c->statement, 'status' => $c->status,
                ])->all(),
            'email_domain_requests' => DB::table('affiliation_domain_requests')->join('organization_affiliation_domains as d', 'd.id', '=', 'affiliation_domain_id')->where('user_id', $userId)->pluck('d.domain')->all(),
            'partner_offers_sent' => PartnerOffer::query()->with('organization')->where('submitted_by', $userId)->get()
                ->map(fn (PartnerOffer $o) => ['organization' => $o->organization->official_name, 'discount_percent' => $o->discount_percent, 'sent' => $o->created_at->toIso8601String()])->all(),
            'invitations_sent' => OrganizationInvitation::query()->where('invited_by', $userId)->count(),
        ];
    }

    public function files(int $userId): array
    {
        return [];
    }

    public function anonymise(int $userId): void
    {
        OrganizationMember::query()->where('user_id', $userId)->delete();
        DB::table('affiliation_domain_requests')->where('user_id', $userId)->delete();
        PartnerOffer::query()->where('submitted_by', $userId)->update(['submitted_by' => null]);
        OrganizationClaim::query()->where('claimant_user_id', $userId)->update(['claimant_position' => 'Removed', 'claimant_work_email' => null, 'statement' => null, 'decision_reason' => null]);

        $email = User::query()->whereKey($userId)->value('email');
        OrganizationInvitation::query()->pending()
            ->where(fn ($q) => $q->where('invited_by', $userId)->orWhere('email_hash', OrganizationInvitation::emailHash((string) $email)))
            ->update(['revoked_at' => now()]);
        OrganizationInvitation::query()->where('accepted_user_id', $userId)->orWhere('email_hash', OrganizationInvitation::emailHash((string) $email))->delete();
    }
}
