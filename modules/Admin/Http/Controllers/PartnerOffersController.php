<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Organizations\Models\PartnerOffer;
use Modules\Organizations\Services\PartnerOffers;

/** Discount offers of journals and publishers: those that wait for a check, and those on the public list. */
class PartnerOffersController
{
    public function __construct(private readonly PartnerOffers $offers) {}

    public function index(Request $request): Response
    {
        $show = $request->query('show') === 'running' ? 'running' : 'waiting';

        return Inertia::render('Admin/Organizations/Partners', [
            'show' => $show,
            'counts' => ['waiting' => PartnerOffer::query()->waiting()->count(), 'running' => PartnerOffer::query()->running()->count()],
            'offers' => PartnerOffer::query()->when($show === 'running', fn ($q) => $q->running(), fn ($q) => $q->waiting())
                ->with(['organization.type', 'organization.representatives'])->oldest('id')->paginate(25)->withQueryString()
                ->through(fn (PartnerOffer $o) => [
                    'ulid' => $o->ulid, 'discount' => $o->discount_percent, 'applies_to' => $o->applies_to, 'conditions' => $o->conditions,
                    'until' => $o->ends_on->toFormattedDateString(), 'sent' => $o->created_at->toFormattedDateString(), 'connected' => $o->is_connected,
                    'organization' => $o->organization->official_name, 'type' => $o->organization->type->name,
                    'verified' => $o->organization->verification_status === 'verified',
                    'website' => $o->organization->website_url, 'public_url' => route('organizations.show', $o->organization->slug),
                    'own' => $this->offers->hasInterest($o, $request->user()),
                ]),
        ]);
    }

    public function approve(Request $request, PartnerOffer $offer): RedirectResponse
    {
        $data = $request->validate(['connected' => ['required', 'boolean']], ['connected.required' => 'Say whether this organization is connected to the people who run the network.']);
        $this->offers->approve($offer, $request->user(), (bool) $data['connected']);

        return back()->with('success', 'Approved. The offer is on the public list.');
    }

    public function decline(Request $request, PartnerOffer $offer): RedirectResponse
    {
        $this->offers->decline($offer, $request->user(), $this->reason($request));

        return back()->with('success', 'Declined. The organization has been told why.');
    }

    public function remove(Request $request, PartnerOffer $offer): RedirectResponse
    {
        $this->offers->remove($offer, $request->user(), $this->reason($request));

        return back()->with('success', 'Removed from the public list. The organization has been told why.');
    }

    private function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']], ['reason.required' => 'Explain why. The organization reads this.'])['reason'];
    }
}
