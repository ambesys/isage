<?php

namespace Modules\Identity\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Identity\Actions\ChangeEmail;
use Modules\Identity\Models\EmailChange;
use Modules\Identity\Services\IdentityConfirmation;
use Modules\Shared\Support\MaskedEmail;

/**
 * The links in the mails open a page with a button. Mail programs open links
 * by themselves to check them, and that must not change anything.
 */
class EmailChangeController
{
    public function __construct(private readonly ChangeEmail $changes) {}

    public function store(Request $request, IdentityConfirmation $confirmation): RedirectResponse
    {
        $confirmation->check($request, $request->user());
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            ...$confirmation->rules($request->user()),
            'code' => ['nullable', 'string', 'max:50'],
        ]);
        $this->changes->request($request->user(), $data['email'], $data['code'] ?? null);

        return back()->with('success', 'We sent a link to the new address. Nothing changes until you open it.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->changes->withdraw($request->user());

        return back()->with('success', 'Your address stays the same.');
    }

    public function show(Request $request, EmailChange $change): View
    {
        return view('auth.email-change-confirm', [
            'change' => $change, 'works' => $change->user_id === $request->user()->id && $change->isWaiting(), 'account' => MaskedEmail::of($request->user()->email),
        ]);
    }

    public function confirm(Request $request, EmailChange $change): RedirectResponse
    {
        $this->changes->confirm($request->user(), $change);

        return redirect()->route('app.settings.account')->with('success', 'Your e-mail address was changed. Use it the next time you sign in.');
    }

    public function stop(EmailChange $change): View
    {
        return view('auth.email-change-undo', ['change' => $change, 'works' => $change->canBeUndone()]);
    }

    public function undo(Request $request, EmailChange $change): RedirectResponse
    {
        if (! $this->changes->undo($change)) {
            return redirect($request->fullUrl());
        }
        // This browser may be signed in to the account as well. End that now, or the message below is lost.
        if ($request->user()?->id === $change->user_id) {
            auth()->guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('login')->with('success', 'Your account is safe again and everyone was signed out. We sent you a link to choose a new password.');
    }
}
