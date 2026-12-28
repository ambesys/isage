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
    public function show(Request $request, BotProtection $bots): View
    {
        // "Report a problem with this page" links here with the address of the page. Only a plain path of this site is used.
        $page = $request->query('page');
        $page = is_string($page) && preg_match('#^/[a-z0-9][a-zA-Z0-9/_-]{0,150}$#', $page) ? $page : null;

        $topic = $request->query('topic');

        return view('platform::contact', [
            'page' => $page,
            'topic' => is_string($topic) && isset(SupportTicket::CATEGORIES[$topic]) ? $topic : ($page ? 'report' : null),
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

        if ($bots->caught($request)) {
            // Silently accept to avoid teaching bots; nothing is stored.
            return redirect()->route('contact')->with('success', 'Thank you. Your message has been received.');
        }

        if (! $bots->passes($request)) {
            // This can be a person, so say that nothing was sent and keep what they wrote.
            return redirect()->to(route('contact').'#bot-check')->withInput()->withErrors([BotProtection::ANSWER_FIELD => BotProtection::message()]);
        }

        ContactMessageReceived::dispatch(SupportTicket::query()->create($data + ['user_id' => $request->user()?->id, 'status' => 'open']));

        return redirect()->route('contact')->with('success', 'Thank you. Your message has been received and we will reply by e-mail.');
    }
}
