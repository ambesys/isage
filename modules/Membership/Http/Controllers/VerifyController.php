<?php

namespace Modules\Membership\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Membership\Services\VerificationLookup;
use Modules\Shared\Enums\PublicIdKind;
use Modules\Shared\Support\PublicId;

/**
 * /verify (lookup form), /verify/{id} for people, organizations and
 * credentials, and the JSON twin /api/v1/verify. Unknown IDs use the same page
 * and status code as known ones.
 */
class VerifyController
{
    public function form(Request $request): Response|RedirectResponse
    {
        if (is_string($input = $request->query('id')) && trim($input) !== '') {
            // People also paste whole links (/verify/…, ror.org/…, orcid.org/…): keep the last part.
            $input = mb_substr(basename(rtrim(trim($input), '/')), 0, 60);
            $id = PublicId::normalise($input);

            return redirect()->route('verify.show', ['id' => PublicId::kindOf($id) ? $id : $input]);
        }

        return $this->noindex(response()->view('membership::verify.form', ['robots' => 'noindex,follow']));
    }

    public function show(Request $request, string $id, VerificationLookup $lookup): Response|RedirectResponse
    {
        // Linked from the home page. Not a real ID, so nothing is looked up or counted.
        if (mb_strtoupper($id) === 'SAMPLE') {
            return $this->noindex(response()->view('membership::verify.result', ['robots' => 'noindex,nofollow', 'result' => [
                'found' => true, 'id' => 'SAMPLE', 'id_display' => 'SAMPLE', 'kind' => PublicIdKind::Credential->value, 'holder_type' => 'individual',
                'status' => 'Sample, not a real certificate', 'status_code' => 'sample', 'category' => 'Researcher', 'name' => 'Sample Member', 'name_withheld' => false,
                'issued_at' => now()->toDateString(), 'member_id' => 'SAM-PLE-000', 'membership_status' => 'Active', 'checked_at' => now()->toIso8601String(),
            ]]));
        }

        $canonical = PublicId::normalise($id);
        if ($canonical !== $id && PublicId::kindOf($canonical)) {
            return redirect()->route('verify.show', ['id' => $canonical], 301);
        }

        $result = $lookup->lookup($id, 'web', $request);
        // Only an organization's page can be indexed. People choose that on their profile,
        // and certificate pages show the printed name.
        $indexable = $result['found'] && $result['kind'] === PublicIdKind::Organization->value
            && settings('seo.index_verify_pages') && site_indexable();

        $response = response()->view('membership::verify.result', ['result' => $result, 'robots' => $indexable ? null : 'noindex,nofollow']);

        return $indexable ? $response : $this->noindex($response);
    }

    public function api(Request $request, VerificationLookup $lookup): JsonResponse
    {
        $data = $request->validate(['id' => ['required', 'string', 'max:60']]);

        return response()->json(['data' => $lookup->lookup($data['id'], 'api', $request)])
            ->header('X-Robots-Tag', 'noindex')
            ->header('Cache-Control', 'no-store');
    }

    private function noindex(Response $response): Response
    {
        return $response->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store');
    }
}
