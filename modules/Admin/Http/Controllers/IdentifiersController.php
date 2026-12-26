<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Ror\RorDirectory;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Organizations\Actions\ManageIdentifiers;
use Modules\Organizations\Models\Organization;

/** ROR IDs, ISSNs and LEIs that representatives added and staff must check (PRD 6.5). */
class IdentifiersController
{
    public function index(RorDirectory $ror, ManageIdentifiers $manage): Response
    {
        $types = IdentifierTypes::organization();
        $describe = fn (?Organization $o) => $o === null ? null : [
            'ulid' => $o->ulid, 'name' => $o->official_name, 'type' => $o->type->name, 'website' => $o->website_url,
            'place' => implode(', ', array_filter([$o->city, $o->countryName()])),
            'public_url' => $o->isPublic() ? route('organizations.show', $o->slug) : null,
            'claimed' => $o->isClaimed(),
        ];

        $queue = LinkedIdentifier::query()->forReview()
            ->whereIn('organization_id', Organization::query()->select('id'))->oldest('id')->paginate(25);

        return Inertia::render('Admin/Organizations/Identifiers', [
            'identifiers' => $queue->through(function (LinkedIdentifier $i) use ($types, $ror, $manage, $describe): array {
                $holder = $manage->holder((string) $types->exclusiveKey($i->type, $i->value));
                $record = $i->type === 'ror' ? $ror->find($i->value) : null;

                return [
                    'ulid' => $i->ulid,
                    'type' => $types->labels()[$i->type],
                    'value' => $i->value,
                    'url' => $types->url($i->type, $i->value),
                    'since' => $i->created_at->toFormattedDateString(),
                    'organization' => $describe(Organization::query()->with('type')->find($i->organization_id)),
                    'registry' => $record ? implode(', ', array_filter([$record->name, $record->city, $record->country_code])) : null,
                    'holder' => $describe($holder ? Organization::withTrashed()->with('type')->find($holder->organization_id) : null),
                    'movable' => $i->type !== 'ror',
                ];
            }),
        ]);
    }

    public function approve(Request $request, LinkedIdentifier $identifier, ManageIdentifiers $manage): RedirectResponse
    {
        $data = $request->validate(['move' => ['boolean']]);
        $manage->approve($identifier, $request->user(), (bool) ($data['move'] ?? false));

        return back()->with('success', 'Identifier confirmed.');
    }

    public function reject(Request $request, LinkedIdentifier $identifier, ManageIdentifiers $manage): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $manage->reject($identifier, $request->user(), $data['reason']);

        return back()->with('success', 'Identifier declined.');
    }
}
