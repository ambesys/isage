<?php

namespace Modules\Platform\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Platform\Services\Analytics;

/** Stores "yes" or "no" to statistics cookies. Works without JavaScript. */
class CookieChoiceController
{
    public function __invoke(Request $request, Analytics $analytics): RedirectResponse
    {
        $data = $request->validate(['choice' => ['required', 'in:yes,no']]);
        $response = redirect()->back(fallback: route('pages.cookies'))
            ->withCookie(cookie(Analytics::COOKIE, $data['choice'], $data['choice'] === 'yes' ? Analytics::YES_MINUTES : Analytics::NO_MINUTES));
        if ($data['choice'] === 'no') {
            foreach ($analytics->forget($request) as $cookie) {
                $response->withCookie($cookie);
            }
        }

        return $response;
    }
}
