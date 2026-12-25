<?php

namespace Modules\Organizations\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Organizations\Models\Organization;

/**
 * Autocomplete for organization pickers (members only). Returns public
 * (active) organizations only, with public fields only.
 */
class OrganizationLookupController
{
    public function __invoke(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';

        $results = Organization::query()->public()
            ->where(fn ($w) => $w->where('official_name', 'like', $like)->orWhere('short_name', 'like', $like))
            ->orderBy('official_name')
            ->limit(10)
            ->get()
            ->map(fn (Organization $o) => [
                'ulid' => $o->ulid,
                'name' => $o->official_name,
                'location' => trim(implode(', ', array_filter([$o->city, $o->countryName()]))),
            ]);

        return response()->json($results);
    }
}
