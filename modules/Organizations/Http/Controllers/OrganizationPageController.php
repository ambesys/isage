<?php

namespace Modules\Organizations\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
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
            'links' => $this->links($organization),
            'people' => $people->preview($organization, $request->user()),
            'seo' => $seo->describe($organization),
            // Null = the site-wide rule.
            'robots' => $seo->indexable($organization) ? null : 'noindex,follow',
        ]);
    }

    /**
     * Website, contact address and identifiers, in the order they are shown.
     *
     * @return array<int, array{title: string, url: string|null, meta: string|null, icon: string|null, letters: string|null, image: string|null, rel: string}>
     */
    private function links(Organization $organization): array
    {
        $types = IdentifierTypes::organization($organization->type->code);
        $row = ['icon' => null, 'letters' => null, 'image' => null, 'rel' => 'noopener'];
        $links = [];
        if ($organization->website_url) {
            $links[] = ['title' => Str::after((string) parse_url($organization->website_url, PHP_URL_HOST), 'www.'), 'url' => $organization->website_url, 'meta' => 'Website', 'icon' => 'world'] + $row;
        }
        if ($organization->public_email) {
            $links[] = ['title' => $organization->public_email, 'url' => null, 'meta' => 'Contact', 'icon' => 'mail'] + $row;
        }

        return [...$links, ...$organization->identifiers()->whereNotIn('status', LinkedIdentifier::HIDDEN)->get()
            ->filter(fn (LinkedIdentifier $i) => $types->has($i->type))
            // ROR first: it is the one that other systems use most.
            ->sortBy(fn (LinkedIdentifier $i) => $i->type === 'ror' ? 0 : 1)
            ->map(fn (LinkedIdentifier $i) => [
                // ROR's display rules allow the short form next to its own icon, linked to the full address.
                'title' => $i->type === 'ror' ? Str::after($i->value, 'https://') : $i->value,
                'url' => $types->url($i->type, $i->value),
                'meta' => implode(' · ', array_filter([$types->labels()[$i->type], ['self_reported' => 'Self-reported', 'staff_reviewed' => 'Checked by our staff'][$i->status] ?? null])),
                'image' => $i->type === 'ror' ? 'images/ror/ror-icon-rgb.svg' : null,
                'icon' => $i->type === 'ror' ? null : 'id',
                'rel' => $i->status === 'self_reported' ? 'nofollow ugc noopener' : 'noopener',
            ] + $row)->values()->all()];
    }
}
