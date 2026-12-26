<?php

namespace Modules\Publications\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Integrations\Registries\RegistryUnavailable;
use Modules\Integrations\Support\Doi;
use Modules\Publications\Services\PublicationSuggestions;

class SuggestionsController
{
    /** Only when the member asks. Nothing is stored. */
    public function index(Request $request, PublicationSuggestions $suggestions): JsonResponse
    {
        $request->validate(['page' => ['integer', 'between:1,50']]);
        $page = $request->integer('page', 1);
        $orcid = $suggestions->orcid($request->user());
        if ($orcid === null) {
            return response()->json(['status' => 'no_orcid']);
        }

        try {
            return response()->json(['status' => 'found'] + $suggestions->for($request->user(), $orcid, $page));
        } catch (RegistryUnavailable) {
            return response()->json(['status' => 'unavailable']);
        }
    }

    public function dismiss(Request $request, PublicationSuggestions $suggestions): RedirectResponse
    {
        $doi = Doi::normalise($request->validate(['doi' => ['required', 'string', 'max:500']])['doi'])
            ?? throw ValidationException::withMessages(['doi' => 'This does not look like a DOI.']);
        $suggestions->dismiss($request->user(), $doi);

        return back();
    }
}
