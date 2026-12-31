<?php

namespace Modules\Membership\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Membership\Models\Supporter;
use Modules\Membership\Models\SupporterPayment;
use Modules\Membership\Services\Supporters;
use Modules\Organizations\Models\PartnerOffer;

class SupporterController
{
    public function __construct(private readonly Supporters $supporters) {}

    /** Public. Until it opens, only staff who manage the settings can see it. */
    public function about(Request $request): View
    {
        $open = $this->supporters->isOpen();
        abort_unless($open || $request->user()?->can('settings.general'), 404);

        return view('membership::supporters', ['plans' => $this->supporters->plans(), 'preview' => ! $open, 'partners' => PartnerOffer::query()->running()->count()]);
    }

    /** The member's own page. Stays open for supporters after new payments are closed. */
    public function show(Request $request): Response
    {
        $supporter = Supporter::query()->with(['payments' => fn ($q) => $q->latest('id')])->firstWhere('user_id', $request->user()->id);
        $open = $this->supporters->isOpen();
        abort_unless($open || $supporter !== null, 404);
        $running = $this->supporters->running($request->user()->id);

        return Inertia::render('App/Supporter', [
            'plans' => $open && $running?->plan !== 'life' ? $this->supporters->plans() : [],
            'running' => $running ? ['plan' => SupporterPayment::PLANS[$running->plan], 'until' => $running->ends_on?->toFormattedDateString(), 'code' => $supporter?->displayCode()] : null,
            'payments' => $supporter?->payments->map(fn (SupporterPayment $p) => [
                'ulid' => $p->ulid, 'plan' => SupporterPayment::PLANS[$p->plan], 'reference' => $p->reference, 'status' => $p->status, 'reason' => $p->reason,
                'from' => $p->starts_on?->toFormattedDateString(), 'until' => $p->ends_on?->toFormattedDateString(), 'on' => $p->created_at->toFormattedDateString(),
            ]) ?? [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->supporters->isOpen(), 404);
        $request->merge(['reference' => strtoupper(trim((string) $request->input('reference')))]);
        $data = $request->validate([
            'plan' => ['required', Rule::in(array_column($this->supporters->plans(), 'key'))],
            'reference' => ['required', 'regex:/^[A-Z0-9]{17}$/'],
        ], ['reference.regex' => 'A PayPal transaction ID has 17 letters and digits. It is in the e-mail from PayPal.'], ['reference' => 'transaction ID']);
        $this->supporters->report($request->user(), $data['plan'], $data['reference']);

        return back()->with('success', 'Thank you. We check the payment and tell you when your code is ready.');
    }

    public function replaceCode(Request $request): RedirectResponse
    {
        $this->supporters->replaceCode($request->user());

        return back()->with('success', 'You have a new code. The old one no longer works.');
    }
}
