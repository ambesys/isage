<?php

namespace Modules\Leads\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Modules\Leads\Models\Lead;
use Modules\Leads\Services\Suppressions;

/** The two links in an invitation. Both are signed, so nobody can make one up for someone else. */
class InvitationController
{
    public const SESSION_KEY = 'invitation';

    /** Remembers the invitation until sign-up, so that we stop writing also when they join with another address. */
    public function open(Request $request, string $lead): RedirectResponse
    {
        if ($request->user() === null) {
            $request->session()->put(self::SESSION_KEY, $lead);
        }

        return redirect('/join');
    }

    /** Only asks. Mail scanners open every link, and that must not remove anyone. */
    public function confirm(Request $request): Response
    {
        return $this->page('leads::stop', ['action' => $request->fullUrl(), 'done' => false]);
    }

    /** The button on that page, or the "unsubscribe" button of the mail program (RFC 8058). */
    public function stop(Request $request, Suppressions $suppressions, string $lead, string $code): Response
    {
        DB::transaction(function () use ($suppressions, $lead, $code) {
            $suppressions->addHashes([$code]);
            Lead::query()->where('ulid', $lead)->where('status', 'new')->delete();
        });

        return $this->page('leads::stop', ['action' => null, 'done' => true]);
    }

    /** @param array<string, mixed> $data */
    private function page(string $view, array $data): Response
    {
        return response()->view($view, $data)->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }
}
