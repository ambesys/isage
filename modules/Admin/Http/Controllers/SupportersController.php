<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Membership\Models\Membership;
use Modules\Membership\Models\SupporterPayment;
use Modules\Membership\Services\Supporters;
use Modules\Shared\Support\PublicId;

/** Payments that members told us about, and the supporters whose time is running. */
class SupportersController
{
    public function __construct(private readonly Supporters $supporters) {}

    public function index(Request $request): Response
    {
        $show = $request->query('show') === 'running' ? 'running' : 'reported';
        $of = fn (string $show) => SupporterPayment::query()->when($show === 'running', fn ($q) => $q->running(), fn ($q) => $q->where('status', 'reported'));

        return Inertia::render('Admin/Supporters', [
            'show' => $show,
            'counts' => ['reported' => $of('reported')->count(), 'running' => $of('running')->count()],
            'open' => $this->supporters->isOpen(),
            'switchedOn' => (bool) settings('supporters.open'),
            'payments' => $of($show)->with('supporter.user')->oldest('id')->paginate(25)->withQueryString()->through(fn (SupporterPayment $p) => [
                'ulid' => $p->ulid, 'plan' => SupporterPayment::PLANS[$p->plan], 'price' => (int) settings("supporters.{$p->plan}_price"), 'reference' => $p->reference,
                'on' => $p->created_at->toFormattedDateString(), 'until' => $p->ends_on?->toFormattedDateString(), 'name' => $p->supporter->user->name, 'member' => $p->supporter->user->ulid,
                'checked' => $p->supporter->first_checked_at?->toFormattedDateString(), 'own' => $p->supporter->user_id === $request->user()->id,
            ]),
        ]);
    }

    /** For a member who paid but could not enter the transaction ID. */
    public function store(Request $request): RedirectResponse
    {
        $request->merge(['reference' => strtoupper(trim((string) $request->input('reference')))]);
        $data = $request->validate(['member_id' => ['required', 'string', 'max:40'], 'plan' => ['required', Rule::in(array_keys(SupporterPayment::PLANS))], 'reference' => ['required', 'regex:/^[A-Z0-9]{17}$/']],
            ['reference.regex' => 'A PayPal transaction ID has 17 letters and digits.'], ['reference' => 'transaction ID', 'member_id' => 'member ID']);
        $member = Membership::query()->with('user')->firstWhere('public_id', PublicId::normalise($data['member_id']))?->user;
        if ($member === null) {
            return back()->withErrors(['member_id' => 'No person has this ID.']);
        }
        DB::transaction(fn () => $this->supporters->confirm($this->supporters->report($member, $data['plan'], $data['reference']), $request->user()));

        return back()->with('success', $member->name.' is now a supporter and has been told.');
    }

    public function confirm(Request $request, SupporterPayment $payment): RedirectResponse
    {
        $this->supporters->confirm($payment, $request->user());

        return back()->with('success', 'Confirmed. The member has been told.');
    }

    public function decline(Request $request, SupporterPayment $payment): RedirectResponse
    {
        $this->supporters->decline($payment, $request->user(), $this->reason($request));

        return back()->with('success', 'Declined. The member has been told why.');
    }

    public function end(Request $request, SupporterPayment $payment): RedirectResponse
    {
        $this->supporters->end($payment, $request->user(), $this->reason($request));

        return back()->with('success', 'Ended. The member has been told. Refunds are made at PayPal.');
    }

    private function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']], ['reason.required' => 'Explain why. The member reads this.'])['reason'];
    }
}
