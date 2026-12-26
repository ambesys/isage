<?php

namespace Modules\Search\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Identity\Models\AcademicRole;
use Modules\Organizations\Models\Organization;
use Modules\Platform\Http\Support\DirectoryInput;
use Modules\Platform\Services\Slugs;
use Modules\Search\Services\PersonCards;
use Modules\Search\Services\Search;
use Modules\Search\Support\Audience;
use Modules\Search\Support\EntityType;
use Modules\Search\Support\SearchQuery;

/** Members who name an organization as a current workplace. */
class OrganizationPeopleController
{
    private const PER_PAGE = 24;

    public function __invoke(Request $request, string $slug, Slugs $slugs, Search $search, PersonCards $cards): View|RedirectResponse
    {
        $organization = Organization::query()->public()->where('slug', $slug)->first();
        if ($organization === null) {
            $moved = Organization::query()->public()->find($slugs->resolveOld((new Organization)->getMorphClass(), $slug));
            abort_unless($moved instanceof Organization, 404);

            return redirect()->route('organizations.people', $moved->slug, 301);
        }

        $roles = AcademicRole::query()->active()->orderBy('sort_order')->pluck('name', 'code')->all();
        $chosen = DirectoryInput::chosen($request, ['q', 'role']);
        $people = $search->find(new SearchQuery(
            type: EntityType::PERSON,
            text: $chosen['q'] ?? '',
            facets: ['organization' => (string) $organization->id] + (isset($chosen['role']) ? ['role' => $chosen['role']] : []),
            page: DirectoryInput::page($request),
            perPage: self::PER_PAGE,
        ), $request->user());
        $address = route('organizations.people', $organization->slug);
        $people->withPath($address)->appends($chosen);
        $audience = Audience::of($request->user());

        return view('search::people', [
            'title' => 'People at '.$organization->official_name,
            'intro' => 'Members who say on their profile that they work or study here now.',
            'pageTitle' => DirectoryInput::title('People at '.$organization->official_name, [], $people->currentPage()),
            'address' => $address,
            'organization' => $organization,
            'results' => $people,
            'cards' => $cards->for($people->getCollection(), $audience, $organization),
            'chosen' => $chosen,
            'options' => ['role' => ['label' => 'Role', 'any' => 'All roles', 'values' => $roles]],
            'isMember' => $audience === Audience::MEMBERS,
        ]);
    }
}
