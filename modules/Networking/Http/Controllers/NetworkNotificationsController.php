<?php

namespace Modules\Networking\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Notifications\Services\NotificationPreferences;

/** The network part of the notification settings. It is saved there too. */
class NetworkNotificationsController
{
    public function __invoke(Request $request, NotificationPreferences $preferences): Response
    {
        return Inertia::render('App/Network/Notifications', [
            'preferences' => array_values(array_filter($preferences->forUser($request->user()->id), fn (array $p) => $p['group'] === 'Network')),
        ]);
    }
}
