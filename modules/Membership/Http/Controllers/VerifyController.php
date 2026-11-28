<?php

namespace Modules\Membership\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Membership\Services\VerificationLookup;

/**
 * /verify (lookup form), /verify/{number} (+ ?c= from the certificate QR) and
 * the JSON twin /api/v1/memberships/verify. "Not found" uses the same page and
 * status code so the response does not act as an oracle.
 */
class VerifyController
{
    public function form(Request $request): Response|RedirectResponse
    {
        if (is_string($number = $request->query('number')) && trim($number) !== '') {
            return redirect()->route('verify.show', ['number' => VerificationLookup::normalise($number)]);
        }

        return $this->noindex(response()->view('membership::verify.form', ['robots' => 'noindex,follow']));
    }

    public function show(Request $request, string $number, VerificationLookup $lookup): Response
    {
        $result = $lookup->lookup($number, $request->query('c') ? (string) $request->query('c') : null, 'web', $request);
        $indexable = $result['found'] && settings('seo.index_verify_pages') && settings('seo.allow_indexing') && app()->isProduction();

        $response = response()->view('membership::verify.result', ['result' => $result, 'robots' => $indexable ? null : 'noindex,nofollow']);

        return $indexable ? $response : $this->noindex($response);
    }

    public function api(Request $request, VerificationLookup $lookup): JsonResponse
    {
        $data = $request->validate([
            'number' => ['required', 'string', 'max:60'],
            'c' => ['nullable', 'string', 'max:30'],
        ]);

        return response()->json(['data' => $lookup->lookup($data['number'], $data['c'] ?? null, 'api', $request)])
            ->header('X-Robots-Tag', 'noindex')
            ->header('Cache-Control', 'no-store');
    }

    private function noindex(Response $response): Response
    {
        return $response->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store');
    }
}
