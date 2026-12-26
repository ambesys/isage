<?php

namespace Modules\Organizations\Domains;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Models\User;
use Modules\Integrations\Ror\RorDirectory;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Models\AffiliationDomain;
use Modules\Organizations\Models\Organization;
use Modules\Platform\Services\Audit;

/**
 * Which e-mail domains confirm an affiliation with an institution (PRD 5.1):
 * those in its ROR record, those its representatives confirmed, and those
 * staff approved. The institution need not have joined.
 */
class AffiliationDomains
{
    public function __construct(
        private readonly EmailDomainRules $rules,
        private readonly PublicSuffixList $suffixes,
        private readonly RorDirectory $ror,
        private readonly Audit $audit,
    ) {}

    /** @return array<int, string> */
    public function accepted(Organization $organization): array
    {
        $rorId = $organization->rorId()->value('value');
        $record = $rorId ? $this->ror->find($rorId) : null;

        return collect($record?->status === 'active' ? $record->domains : [])
            ->merge($organization->verification_status === 'verified' ? $organization->domains()->whereNotNull('verified_at')->pluck('domain') : [])
            ->merge(AffiliationDomain::query()->where('organization_id', $organization->id)->where('status', 'approved')->pluck('domain'))
            ->filter(fn (string $d) => $this->rules->refusal($d) === null)
            ->unique()->values()->all();
    }

    public function accepts(Organization $organization, string $domain): bool
    {
        return collect($this->accepted($organization))->contains(fn (string $d) => $this->rules->covers($d, $domain));
    }

    /**
     * Asks staff, once per institution, whether the domain of its website can
     * be used. False when this address has nothing to do with that website.
     */
    public function ask(Organization $organization, User $user, string $domain): bool
    {
        $site = $this->siteDomain($organization);
        if ($site === null || ! $this->rules->covers($site, $domain)) {
            return false;
        }

        [$row, $isNew] = DB::transaction(function () use ($organization, $user, $site): array {
            $row = AffiliationDomain::query()->createOrFirst(['organization_id' => $organization->id, 'domain' => $site]);
            if ($row->wasRecentlyCreated || $row->status === 'pending') {
                $row->requesters()->syncWithoutDetaching([$user->id]);
            }

            return [$row, $row->wasRecentlyCreated];
        });
        if ($row->status === 'declined') {
            return false;
        }

        if ($isNew) {
            $staff = User::permission('organizations.manage')->get()->merge(User::role('super_admin')->get())->unique('id');
            Notification::send($staff, new PlatformNotice('data_import', 'An e-mail domain needs a check', ["A member wants to confirm a work e-mail at {$site} for {$organization->official_name}."], 'Review e-mail domains', route('admin.email-domains.index')));
        }

        return true;
    }

    /**
     * What staff can approve: the registered domain, or only the website's own
     * host when the institution sits under a larger one's domain.
     *
     * @return array<int, string>
     */
    public function options(AffiliationDomain $row): array
    {
        $host = $this->host($row->organization);

        return array_values(array_unique(array_filter([$row->domain, $host !== null && str_ends_with($host, '.'.$row->domain) ? $host : null])));
    }

    public function approve(AffiliationDomain $row, User $staff, string $domain): void
    {
        $this->decide($row, $staff, function (AffiliationDomain $locked) use ($staff, $domain): void {
            if (! in_array($domain, $this->options($locked), true) || $this->rules->refusal($domain) !== null) {
                $this->fail('This domain cannot be approved.');
            }

            $decided = ['decided_by' => $staff->id, 'decided_at' => now()];
            $locked->update($decided + ['status' => $domain === $locked->domain ? 'approved' : 'declined']);
            if ($domain !== $locked->domain) {
                AffiliationDomain::query()->updateOrCreate(['organization_id' => $locked->organization_id, 'domain' => $domain], $decided + ['status' => 'approved']);
            }
            $this->audit->record('organization.email_domain_approved', $locked->organization, ['domain' => $domain], $staff->id, 'admin');
        }, 'You can now confirm your work e-mail', "Our staff checked {$domain} for {$row->organization->official_name}. If your work address is there, you can now get your code.");
    }

    public function decline(AffiliationDomain $row, User $staff): void
    {
        $this->decide($row, $staff, function (AffiliationDomain $locked) use ($staff): void {
            $locked->update(['status' => 'declined', 'decided_by' => $staff->id, 'decided_at' => now()]);
            $this->audit->record('organization.email_domain_declined', $locked->organization, ['domain' => $locked->domain], $staff->id, 'admin');
        }, 'Work e-mail cannot be used here', "We cannot use addresses at {$row->domain} to confirm an affiliation with {$row->organization->official_name}. You can upload a document instead.");
    }

    /** Stops new confirmations. Existing ones run to their normal expiry. */
    public function withdraw(AffiliationDomain $row, User $staff): void
    {
        $this->assertNoInterest($row, $staff);
        if ($row->status !== 'approved') {
            $this->fail('This domain is not approved.');
        }
        $row->update(['status' => 'declined', 'decided_by' => $staff->id, 'decided_at' => now()]);
        $this->audit->record('organization.email_domain_withdrawn', $row->organization, ['domain' => $row->domain], $staff->id, 'admin');
    }

    /** @param callable(AffiliationDomain): void $carryOut */
    private function decide(AffiliationDomain $row, User $staff, callable $carryOut, string $title, string $line): void
    {
        $waiting = DB::transaction(function () use ($row, $staff, $carryOut) {
            $locked = AffiliationDomain::query()->whereKey($row->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                $this->fail('Someone already decided about this domain.');
            }
            $this->assertNoInterest($locked, $staff);
            $waiting = $locked->requesters()->get();
            $carryOut($locked);
            $locked->requesters()->detach();

            return $waiting;
        });

        Notification::send($waiting, new PlatformNotice('verification_update', $title, [$line], 'Open verification', route('app.verification.create')));
    }

    private function assertNoInterest(AffiliationDomain $row, User $staff): void
    {
        if ($row->organization->roleOf($staff) !== null || $row->requesters()->whereKey($staff->id)->exists()) {
            $this->fail('You have an interest in this organization, so another member of staff must decide.');
        }
    }

    private function siteDomain(Organization $organization): ?string
    {
        $host = $this->host($organization);

        return $host === null ? null : ($this->suffixes->registrable($host) ?? $host);
    }

    private function host(Organization $organization): ?string
    {
        $host = $organization->website_url ? parse_url($organization->website_url, PHP_URL_HOST) : null;
        if (! is_string($host) || filter_var($host, FILTER_VALIDATE_IP)) {
            return null;
        }
        $host = mb_strtolower($host);

        return (string) preg_replace('/^www\d?\./', '', idn_to_ascii($host) ?: $host);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['domain' => $message]);
    }
}
