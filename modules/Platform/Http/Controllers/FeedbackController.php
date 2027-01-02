<?php

namespace Modules\Platform\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Platform\Events\ContactMessageReceived;
use Modules\Platform\Models\SupportTicket;

/** The button "Feedback" of signed-in members. It arrives with the contact messages. */
class FeedbackController
{
    public function __invoke(Request $request): Response
    {
        $data = $request->validate(['body' => ['required', 'string', 'min:5', 'max:2000'], 'page' => ['nullable', 'string', 'max:300']]);
        // Only a plain path of this site, without what follows a question mark.
        $page = preg_match('#^/[a-zA-Z0-9/_-]{0,150}$#', $data['page'] ?? '') ? $data['page'] : null;

        ContactMessageReceived::dispatch(SupportTicket::query()->create([
            'user_id' => $request->user()->id, 'name' => $request->user()->name, 'email' => $request->user()->email,
            'category' => 'feedback', 'subject' => $page ? 'Feedback on '.$page : 'Feedback', 'body' => $data['body'], 'status' => 'open',
        ]));

        return response()->noContent();
    }
}
