<?php

namespace Modules\Platform\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Old addresses of pages that have moved. They are in e-mails and notifications that were already sent.
 * Usage: Route::get('/old/{id}', MovedPageController::class)->defaults('to', '/app/new/{id}#part')
 */
class MovedPageController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $parameters = $request->route()->originalParameters();
        [$path, $part] = array_pad(explode('#', (string) $parameters['to'], 2), 2, null);
        foreach ($parameters as $name => $value) {
            $path = str_replace('{'.$name.'}', rawurlencode((string) $value), $path);
        }
        $query = $request->getQueryString();

        return redirect(url($path).($query ? '?'.$query : '').($part ? '#'.$part : ''), 301);
    }
}
