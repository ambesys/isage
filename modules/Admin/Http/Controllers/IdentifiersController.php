<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Registries\CompanyRegistry;
use Modules\Integrations\Registries\JournalRegistry;
use Modules\Integrations\Registries\RegistryUnavailable;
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
            ->whereIn('organization_id', Organization::query()->reviewed()->select('id'))->oldest('id')->paginate(25);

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
                    'lookup' => $i->type !== 'ror',
                    'movable' => $i->type !== 'ror',
                ];
            }),
        ]);
    }

    /** What the public registry says, when staff ask for it. */
    public function registry(LinkedIdentifier $identifier, JournalRegistry $journals, CompanyRegistry $companies): JsonResponse
    {
        abort_unless(in_array($identifier->type, ['issn_print', 'issn_online', 'lei'], true), 404);

        try {
            $record = $identifier->type === 'lei' ? $companies->find($identifier->value) : $journals->find($identifier->value);
        } catch (RegistryUnavailable) {
            return response()->json(['status' => 'unavailable']);
        }

        return response()->json($record === null ? ['status' => 'not_found'] : [
            'status' => 'found', 'source' => $record['source'], 'name' => $record['name'],
            'detail' => implode(', ', array_filter([$record['publisher'] ?? null, $record['website'] ?? null, $record['city'] ?? null, $record['country_code'] ?? null, ($record['active'] ?? true) ? null : 'no longer active'])),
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
