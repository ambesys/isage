<?php

namespace Modules\Notifications\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Identity\Models\User;
use Modules\Notifications\Services\News;
use Modules\Notifications\Support\NewsIssues;

class NewsController
{
    /** The public page of an issue, where its buttons lead. */
    public function show(string $issue): View
    {
        abort_unless(isset(NewsIssues::ALL[$issue]), 404);

        return view("notifications::news.{$issue}-page", ['title' => NewsIssues::ALL[$issue]['title']]);
    }

    /** Only asks. Mail scanners open every link, and that must not change anything. */
    public function confirm(Request $request): Response
    {
        return $this->page(['action' => $request->fullUrl(), 'done' => false]);
    }

    /** The button on that page, or the "unsubscribe" button of the mail program (RFC 8058). */
    public function stop(string $user, News $news): Response
    {
        $member = User::query()->where('ulid', $user)->first();
        if ($member !== null) {
            $news->stop($member);
        }

        return $this->page(['action' => null, 'done' => true]);
    }

    /** @param array<string, mixed> $data */
    private function page(array $data): Response
    {
        return response()->view('notifications::news.stop', $data)->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }
}
