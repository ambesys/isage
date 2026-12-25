<?php

namespace Modules\Notifications\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Notifications\Services\NotificationPreferences;
use Modules\Notifications\Support\NotificationTypes;

class NotificationsController
{
    public function index(Request $request): Response
    {
        return Inertia::render('App/Notifications/Index', [
            'notifications' => $request->user()->notifications()->paginate(20)
                ->through(fn (DatabaseNotification $n) => [
                    'id' => $n->id,
                    'title' => $n->data['title'] ?? '',
                    'body' => $n->data['body'] ?? '',
                    'url' => $this->safeUrl($n->data['url'] ?? null),
                    'read' => $n->read(),
                    'created_at' => Carbon::parse($n->getAttribute('created_at'))->diffForHumans(),
                ]),
        ]);
    }

    public function read(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        $url = $this->safeUrl($notification->data['url'] ?? null);

        return $url ? redirect()->to($url) : back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('success', 'All notifications marked as read.');
    }

    public function preferences(Request $request, NotificationPreferences $preferences): Response
    {
        return Inertia::render('App/Settings/Notifications', [
            'preferences' => $preferences->forUser($request->user()->id, $request->user()->can('integrations.manage')),
        ]);
    }

    public function updatePreferences(Request $request, NotificationPreferences $preferences): RedirectResponse
    {
        $data = $request->validate([
            'preferences' => ['required', 'array'],
            'preferences.*.mail' => ['required', 'boolean'],
            'preferences.*.in_app' => ['required', 'boolean'],
        ]);

        $preferences->update($request->user()->id, array_intersect_key($data['preferences'], NotificationTypes::TYPES));

        return back()->with('success', 'Notification preferences saved.');
    }

    /** Only same-site links are followed from a notification. */
    private function safeUrl(mixed $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        return str_starts_with($url, url('/')) ? $url : null;
    }
}
