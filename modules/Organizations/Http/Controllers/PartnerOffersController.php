<?php

namespace Modules\Organizations\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\PartnerOffer;
use Modules\Organizations\Services\PartnerOffers;
use Modules\Organizations\Services\Workspace;

/** The public list of partner journals, and the "Partner offer" tab in a journal's or publisher's workspace. */
class PartnerOffersController
{
    public function __construct(private readonly PartnerOffers $offers) {}

    public function index(): View
    {
        return view('organizations::partners', [
            // By name only: no partner can get a better place.
            'offers' => PartnerOffer::query()->running()->with(['organization.type', 'organization.logo'])->get()
                ->sortBy(fn (PartnerOffer $o) => mb_strtolower($o->organization->official_name))->values(),
            'least' => (int) settings('partners.min_discount'),
            'supporting' => (bool) settings('supporters.open'),
        ]);
    }

    public function show(Request $request, Organization $organization, Workspace $workspace): Response
    {
        $this->allow($organization);
        $all = PartnerOffer::query()->where('organization_id', $organization->id)->latest('id')->limit(20)->get();

        return Inertia::render('App/Org/Partner', [
            'workspace' => $workspace->frame($organization, $request->user()),
            'offers' => $all->map(fn (PartnerOffer $o) => [
                'ulid' => $o->ulid, 'discount_percent' => $o->discount_percent, 'applies_to' => $o->applies_to, 'conditions' => $o->conditions,
                'ends_on' => $o->ends_on->toDateString(), 'until' => $o->ends_on->toFormattedDateString(), 'reason' => $o->decision_reason,
                'status' => $o->status === 'approved' && $o->isOver() ? 'expired' : $o->status,
            ]),
            'least' => (int) settings('partners.min_discount'),
            'supporting' => (bool) settings('supporters.open'),
            'dates' => ['min' => today()->addMonth()->toDateString(), 'max' => today()->addYears(3)->toDateString()],
        ]);
    }

    public function store(Request $request, Organization $organization): RedirectResponse
    {
        $this->allow($organization);
        $data = $request->validate([
            'discount_percent' => ['required', 'integer', 'min:'.(int) settings('partners.min_discount'), 'max:100'],
            'applies_to' => ['required', 'string', 'min:10', 'max:500'],
            'conditions' => ['nullable', 'string', 'max:1000'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.today()->addMonth()->toDateString(), 'before_or_equal:'.today()->addYears(3)->toDateString()],
            'terms' => ['accepted'],
        ], ['terms.accepted' => 'Please confirm the partner terms.', 'applies_to.min' => 'Name the journals and the fees, for example "Article fee of all our journals".'], ['ends_on' => 'last day']);
        unset($data['terms']);
        $this->offers->submit($organization, $request->user(), $data);

        return back()->with('success', 'Offer sent. Our staff check it and tell you the result.');
    }

    public function destroy(Organization $organization, string $offer): RedirectResponse
    {
        $this->allow($organization);
        $this->offers->stop($organization, PartnerOffer::query()->where('organization_id', $organization->id)->where('ulid', $offer)->firstOrFail());

        return back()->with('success', 'The offer has ended.');
    }

    private function allow(Organization $organization): void
    {
        abort_unless(PartnerOffers::open($organization), 404);
        Gate::authorize('manageRepresentatives', $organization); // owners and admins
    }
}
