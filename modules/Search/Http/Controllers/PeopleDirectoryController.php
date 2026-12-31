<?php

namespace Modules\Search\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Identity\Enums\RoleGroup;
use Modules\Identity\Models\AcademicRole;
use Modules\Integrations\Models\SubjectArea;
use Modules\Organizations\Models\Organization;
use Modules\Platform\Http\Support\DirectoryInput;
use Modules\Search\Services\DirectoryFilters;
use Modules\Search\Services\PersonCards;
use Modules\Search\Services\Search;
use Modules\Search\Support\Audience;
use Modules\Search\Support\EntityType;
use Modules\Search\Support\SearchQuery;
use Symfony\Component\Intl\Countries;

/** /members, and /researchers and /educators: the same members by the group their academic roles belong to. */
class PeopleDirectoryController
{
    public const DIRECTORIES = [
        // Everybody in the other two lists while they are open, and nobody else.
        'members' => ['title' => 'Members', 'group' => null, 'intro' => 'Researchers and educators who chose to be listed. Pick a type, or narrow the list by subject, organization or country.'],
        'researchers' => ['title' => 'Researchers', 'group' => RoleGroup::Researcher, 'intro' => 'Research scholars, doctoral and postdoctoral researchers, scientists and independent researchers.'],
        'educators' => ['title' => 'Educators', 'group' => RoleGroup::Educator, 'intro' => 'Professors, lecturers, teachers, supervisors, librarians and academic administrators.'],
    ];

    private const PER_PAGE = 24;

    public function __invoke(Request $request, string $directory, Search $search, PersonCards $cards, DirectoryFilters $filters): View
    {
        ['title' => $title, 'group' => $group, 'intro' => $intro] = self::DIRECTORIES[$directory];
        $audience = Audience::of($request->user());
        $groups = collect($group ? [$group] : array_column(self::DIRECTORIES, 'group'))->filter()
            ->filter(fn (RoleGroup $g) => settings()->directoryOpen(collect(self::DIRECTORIES)->search(fn (array $d) => $d['group'] === $g)))->map(fn (RoleGroup $g) => $g->value)->all();
        abort_if($groups === [], 404);
        $roles = AcademicRole::query()->active()->whereIn('role_group', $groups)->orderBy('sort_order')->pluck('name', 'code')->all();

        $chosen = DirectoryInput::chosen($request, ['q', 'role', 'subject', 'country', 'institution']);
        $organization = isset($chosen['institution']) ? Organization::query()->public()->where('slug', $chosen['institution'])->first() : null;

        // A value that does not exist finds nobody. Ignoring it would show everybody.
        $role = $chosen['role'] ?? null;
        $people = $search->find(new SearchQuery(
            type: EntityType::PERSON,
            text: $chosen['q'] ?? '',
            country: $chosen['country'] ?? null,
            facets: ['role' => $role === null ? array_map(strval(...), array_keys($roles)) : (isset($roles[$role]) ? $role : [])]
                + (isset($chosen['subject']) ? ['subject' => $chosen['subject']] : [])
                + (isset($chosen['institution']) ? ['organization' => (string) ($organization->id ?? 0)] : []),
            page: DirectoryInput::page($request),
            perPage: self::PER_PAGE,
        ), $request->user());
        $people->withPath(route('directory.'.$directory))->appends($chosen);

        $base = new SearchQuery(EntityType::PERSON, facets: ['role' => array_map(strval(...), array_keys($roles))]);
        $subject = $chosen['subject'] ?? null;

        return view('search::people', [
            'title' => $title,
            'intro' => $intro,
            'pageTitle' => DirectoryInput::title($title, [
                $role !== null ? ($roles[$role] ?? null) : null,
                $subject !== null ? SubjectArea::query()->where('slug', $subject)->value('name') : null,
                $organization?->official_name,
                isset($chosen['country']) && Countries::exists($chosen['country']) ? Countries::getName($chosen['country']) : null,
            ], $people->currentPage()),
            'address' => route('directory.'.$directory),
            'results' => $people,
            'cards' => $cards->for($people->getCollection(), $audience),
            'chosen' => $chosen,
            'options' => [
                'role' => ['label' => 'Role', 'any' => 'All roles', 'values' => $roles],
                'subject' => ['label' => 'Subject', 'any' => 'All subjects', 'values' => $filters->subjects($directory, $base, $audience, $subject)],
                'institution' => ['label' => 'Organization', 'any' => 'All organizations', 'values' => $filters->organizations($directory, $base, $audience, $organization)],
                'country' => ['label' => 'Country', 'any' => 'All countries', 'values' => $filters->countries($directory, $base, $audience)],
            ],
            'isMember' => $audience === Audience::MEMBERS,
        ]);
    }

    public function profile(string $username): RedirectResponse
    {
        return redirect()->route('profiles.show', $username, 301);
    }
}
