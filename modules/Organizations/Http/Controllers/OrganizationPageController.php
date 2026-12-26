<?php

namespace Modules\Organizations\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Organizations\Contracts\OrganizationPeople;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Seo\OrganizationSeo;
use Modules\Platform\Services\Slugs;

/**
 * Public organization profile (Blade, server-rendered).
 */
class OrganizationPageController
{
    public function show(Request $request, string $slug, Slugs $slugs, OrganizationPeople $people, OrganizationSeo $seo): View|RedirectResponse
    {
        $organization = Organization::query()->with(['type', 'logo', 'departments', 'parent'])->where('slug', $slug)->first();

        if (! $organization) {
            $previousId = $slugs->resolveOld((new Organization)->getMorphClass(), $slug);
            $moved = $previousId ? Organization::query()->find($previousId) : null;
            abort_unless($moved !== null, 404);

            return redirect()->route('organizations.show', $moved->slug, 301);
        }

        // Pending, rejected or suspended organizations are invisible to the public (404, not 403).
        abort_unless(Gate::allows('view', $organization) && $organization->isPublic(), 404);

        $claimed = $organization->isClaimed();

        return view('organizations::show', [
            'organization' => $organization,
            'claimed' => $claimed,
            'claimable' => ! $organization->hasOwner(),
            'identifiers' => $this->identifiers($organization),
            'people' => $people->preview($organization, $request->user()),
            'seo' => $seo->describe($organization),
            // Null = the site-wide rule.
            'robots' => $seo->indexable($organization) ? null : 'noindex,follow',
        ]);
    }

    /** @return array<int, array{label: string, value: string, url: ?string, note: ?string}> */
    private function identifiers(Organization $organization): array
    {
        $types = IdentifierTypes::organization($organization->type->code);

        return $organization->identifiers()->whereNotIn('status', LinkedIdentifier::HIDDEN)->get()
            ->filter(fn (LinkedIdentifier $i) => $types->has($i->type))
            ->map(fn (LinkedIdentifier $i) => [
                'label' => $types->labels()[$i->type],
                'value' => $i->value,
                'url' => $types->url($i->type, $i->value),
                'note' => ['self_reported' => 'Self-reported', 'staff_reviewed' => 'Checked by our staff'][$i->status] ?? null,
            ])->values()->all();
    }
}
