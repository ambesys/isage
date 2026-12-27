<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Models\User;
use Modules\Platform\Console\PurgeContactMessages;
use Modules\Platform\Models\SupportTicket;
use Modules\Platform\Services\Audit;

/** Messages from the public contact form. Staff answer them by e-mail. */
class ContactMessagesController
{
    public function index(Request $request): Response
    {
        $show = $request->query('show') === 'closed' ? 'closed' : 'open';

        return Inertia::render('Admin/Messages/Index', [
            'show' => $show,
            'open' => SupportTicket::query()->where('status', 'open')->count(),
            'months' => PurgeContactMessages::KEEP_MONTHS,
            'messages' => SupportTicket::query()->where('status', $show)
                ->when($show === 'open', fn ($q) => $q->orderBy('id'), fn ($q) => $q->orderByDesc('closed_at')->orderByDesc('id'))
                ->paginate(25)->withQueryString()
                ->through(fn (SupportTicket $t) => [
                    'id' => $t->ulid, 'subject' => $t->subject, 'name' => $t->name,
                    'category' => SupportTicket::CATEGORIES[$t->category] ?? $t->category, 'since' => $t->created_at->toFormattedDateString(),
                ]),
        ]);
    }

    public function show(Request $request, SupportTicket $ticket): Response
    {
        $sender = $ticket->user_id ? User::query()->find($ticket->user_id) : null;

        return Inertia::render('Admin/Messages/Show', [
            'message' => [
                'id' => $ticket->ulid,
                'open' => $ticket->status === 'open',
                'subject' => $ticket->subject,
                'body' => $ticket->body,
                'name' => $ticket->name,
                'email' => $ticket->email,
                'category' => SupportTicket::CATEGORIES[$ticket->category] ?? $ticket->category,
                'sent' => $ticket->created_at->isoFormat('D MMMM YYYY, HH:mm').' UTC',
                'closed' => $ticket->closed_at ? $ticket->closed_at->toFormattedDateString().' by '.(User::query()->whereKey($ticket->closed_by)->value('name') ?? 'a former colleague') : null,
                'reply' => 'mailto:'.rawurlencode($ticket->email).'?subject='.rawurlencode('Re: '.$ticket->subject),
            ],
            // The form accepts any address, so only a match shows that the member wrote it.
            'member' => $sender ? [
                'name' => $sender->name,
                'url' => $request->user()->can('members.view') ? route('admin.members.show', $sender) : null,
                'same_email' => mb_strtolower($sender->email) === mb_strtolower($ticket->email),
            ] : null,
        ]);
    }

    public function update(Request $request, SupportTicket $ticket, Audit $audit): RedirectResponse
    {
        $open = $request->validate(['open' => ['required', 'boolean']])['open'];
        $ticket->update($open ? ['status' => 'open', 'closed_at' => null, 'closed_by' => null] : ['status' => 'closed', 'closed_at' => now(), 'closed_by' => $request->user()->id]);
        $audit->record($open ? 'support.reopened' : 'support.closed', $ticket);

        return $open ? back()->with('success', 'Message opened again.') : redirect()->route('admin.messages.index')->with('success', 'Message closed.');
    }
}
