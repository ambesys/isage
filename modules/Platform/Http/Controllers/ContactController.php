<?php

namespace Modules\Platform\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Platform\Events\ContactMessageReceived;
use Modules\Platform\Models\SupportTicket;
use Modules\Platform\Services\BotProtection;

class ContactController
{
    public function show(BotProtection $bots): View
    {
        return view('platform::contact', [
            'categories' => SupportTicket::CATEGORIES,
            'turnstileSiteKey' => $bots->enabled() ? $bots->siteKey() : null,
        ]);
    }

    public function store(Request $request, BotProtection $bots): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'category' => ['required', Rule::in(array_keys(SupportTicket::CATEGORIES))],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'min:20', 'max:5000'],
        ]);

        if (! $bots->passes($request)) {
            // Silently accept to avoid teaching bots; nothing is stored.
            return redirect()->route('contact')->with('success', 'Thank you. Your message has been received.');
        }

        ContactMessageReceived::dispatch(SupportTicket::query()->create($data + ['user_id' => $request->user()?->id, 'status' => 'open']));

        return redirect()->route('contact')->with('success', 'Thank you. Your message has been received and we will reply by e-mail.');
    }
}
