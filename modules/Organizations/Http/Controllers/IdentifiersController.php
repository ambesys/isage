<?php

namespace Modules\Organizations\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Organizations\Actions\ManageIdentifiers;
use Modules\Organizations\Models\Organization;

/** Linked identifiers in the organization workspace. */
class IdentifiersController
{
    public function store(Request $request, Organization $organization, ManageIdentifiers $identifiers): RedirectResponse
    {
        Gate::authorize('update', $organization);
        $data = $request->validate(['type' => ['required', 'string'], 'value' => ['required', 'string', 'max:500']], [], ['value' => 'ID or address']);
        $added = $identifiers->add($organization, $request->user(), $data['type'], $data['value']);

        return back()->with('success', in_array($added->type, IdentifierTypes::organization()->exclusive(), true)
            ? 'Identifier added. Our staff will check that it belongs to this organization.'
            : 'Identifier added.');
    }

    public function destroy(Request $request, Organization $organization, LinkedIdentifier $identifier, ManageIdentifiers $identifiers): RedirectResponse
    {
        Gate::authorize('update', $organization);
        abort_unless($identifier->organization_id === $organization->id, 404);
        $identifiers->remove($organization, $request->user(), $identifier);

        return back()->with('success', 'Identifier removed.');
    }
}
