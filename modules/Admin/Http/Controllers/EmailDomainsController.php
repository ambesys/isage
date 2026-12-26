<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Organizations\Domains\AffiliationDomains;
use Modules\Organizations\Models\AffiliationDomain;
use Modules\Organizations\Models\Organization;

/** Staff check, once per institution, which e-mail domain its people use. */
class EmailDomainsController
{
    public function index(AffiliationDomains $domains): Response
    {
        $rows = fn (string $status) => AffiliationDomain::query()->with('organization')->whereHas('organization')->where('status', $status);

        return Inertia::render('Admin/Organizations/EmailDomains', [
            'pending' => $rows('pending')->withCount('requesters')->oldest('id')->paginate(25)->through(fn (AffiliationDomain $d) => $this->describe($d) + [
                'options' => $domains->options($d),
                'waiting' => $d->getAttribute('requesters_count'),
                'since' => $d->created_at->toFormattedDateString(),
                'others' => Organization::query()->public()->whereKeyNot($d->organization_id)->where('website_url', 'like', '%'.$d->domain.'%')->limit(5)->pluck('official_name'),
            ]),
            'approved' => $rows('approved')->latest('decided_at')->paginate(25, pageName: 'approved')->through(fn (AffiliationDomain $d) => $this->describe($d) + ['since' => $d->decided_at?->toFormattedDateString()]),
        ]);
    }

    public function approve(Request $request, AffiliationDomain $domain, AffiliationDomains $domains): RedirectResponse
    {
        $data = $request->validate(['domain' => ['required', 'string', 'max:191']]);
        $domains->approve($domain, $request->user(), $data['domain']);

        return back()->with('success', 'Domain approved. The members who asked have been told.');
    }

    public function decline(Request $request, AffiliationDomain $domain, AffiliationDomains $domains): RedirectResponse
    {
        $domains->decline($domain, $request->user());

        return back()->with('success', 'Domain declined.');
    }

    public function withdraw(Request $request, AffiliationDomain $domain, AffiliationDomains $domains): RedirectResponse
    {
        $domains->withdraw($domain, $request->user());

        return back()->with('success', 'Approval withdrawn.');
    }

    /** @return array<string, mixed> */
    private function describe(AffiliationDomain $d): array
    {
        $o = $d->organization;

        return [
            'ulid' => $d->ulid, 'domain' => $d->domain, 'organization' => $o->official_name,
            'place' => implode(', ', array_filter([$o->city, $o->countryName()])), 'website' => $o->website_url,
            'public_url' => $o->isPublic() ? route('organizations.show', $o->slug) : null,
        ];
    }
}
