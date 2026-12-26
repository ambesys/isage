<?php

namespace Modules\Search\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Identity\Enums\RoleGroup;
use Modules\Identity\Models\AcademicRole;
use Modules\Integrations\Models\SubjectArea;
use Modules\Organizations\Models\Organization;
use Modules\Search\Services\DirectoryFilters;
use Modules\Search\Services\PersonCards;
use Modules\Search\Services\Search;
use Modules\Search\Support\Audience;
use Modules\Search\Support\EntityType;
use Modules\Search\Support\SearchQuery;
use Symfony\Component\Intl\Countries;

/** /researchers and /educators: members by the group their academic roles belong to. */
class PeopleDirectoryController
{
    public const DIRECTORIES = [
        'researchers' => ['title' => 'Researchers', 'group' => RoleGroup::Researcher, 'intro' => 'Research scholars, doctoral and postdoctoral researchers, scientists and independent researchers.'],
        'educators' => ['title' => 'Educators', 'group' => RoleGroup::Educator, 'intro' => 'Professors, lecturers, teachers, supervisors, librarians and academic administrators.'],
    ];

    private const PER_PAGE = 24;

    private const LAST_PAGE = 1000;

    public function __invoke(Request $request, string $directory, Search $search, PersonCards $cards, DirectoryFilters $filters): View
    {
        ['title' => $title, 'group' => $group, 'intro' => $intro] = self::DIRECTORIES[$directory];
        $audience = Audience::of($request->user());
        $roles = AcademicRole::query()->active()->where('role_group', $group->value)->orderBy('sort_order')->pluck('name', 'code')->all();

        $chosen = array_filter([
            'q' => $this->text($request, 'q'),
            'role' => $this->text($request, 'role'),
            'subject' => $this->text($request, 'subject'),
            'country' => strtoupper($this->text($request, 'country')),
            'institution' => $this->text($request, 'institution'),
        ], fn (string $v) => $v !== '');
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
            page: max(1, min(self::LAST_PAGE, $request->integer('page', 1))),
            perPage: self::PER_PAGE,
        ), $request->user());
        $people->withPath(route('directory.'.$directory))->appends($chosen);

        $base = new SearchQuery(EntityType::PERSON, facets: ['role' => array_map(strval(...), array_keys($roles))]);
        $subject = $chosen['subject'] ?? null;

        return view('search::people', [
            'title' => $title,
            'intro' => $intro,
            'pageTitle' => $this->pageTitle($title, array_filter([
                $role !== null ? ($roles[$role] ?? null) : null,
                $subject !== null ? SubjectArea::query()->where('slug', $subject)->value('name') : null,
                $organization?->official_name,
                isset($chosen['country']) && Countries::exists($chosen['country']) ? Countries::getName($chosen['country']) : null,
            ]), $people->currentPage()),
            'address' => route('directory.'.$directory),
            'people' => $people,
            'cards' => $cards->for($people->getCollection(), $audience),
            'chosen' => $chosen,
            'options' => [
                'role' => ['label' => 'Role', 'any' => 'All roles', 'values' => $roles],
                'subject' => ['label' => 'Subject', 'any' => 'All subjects', 'values' => $filters->subjects($directory, $base, $audience, $subject)],
                'institution' => ['label' => 'Institution', 'any' => 'All institutions', 'values' => $filters->organizations($directory, $base, $audience, $organization)],
                'country' => ['label' => 'Country', 'any' => 'All countries', 'values' => $filters->countries($directory, $base, $audience)],
            ],
            'isMember' => $audience === Audience::MEMBERS,
        ]);
    }

    public function profile(string $username): RedirectResponse
    {
        return redirect()->route('profiles.show', $username, 301);
    }

    private function text(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? trim(mb_substr($value, 0, 200)) : '';
    }

    /**
     * For example "Researchers: Computer Science, India – Page 3".
     *
     * @param  array<int, string>  $context
     */
    private function pageTitle(string $title, array $context, int $page): string
    {
        return $title.($context !== [] ? ': '.implode(', ', $context) : '').($page > 1 ? " – Page {$page}" : '');
    }
}
