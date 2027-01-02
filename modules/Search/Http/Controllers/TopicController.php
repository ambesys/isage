<?php

namespace Modules\Search\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Integrations\Models\SubjectArea;
use Modules\Search\Services\PersonCards;
use Modules\Search\Services\PublicationCards;
use Modules\Search\Services\Search;
use Modules\Search\Services\Topics;
use Modules\Search\Support\Audience;
use Modules\Search\Support\EntityType;
use Modules\Search\Support\SearchQuery;

class TopicController
{
    private const PEOPLE = 6;

    private const PUBLICATIONS = 10;

    public function index(Topics $topics): View
    {
        $all = $topics->all();
        $fields = $all->where('level', SubjectArea::FIELD)->values();

        return view('search::topics', [
            // Under each broad field, its narrower subjects. A field is always at least as large as they are.
            'groups' => $fields->map(fn (SubjectArea $field) => ['field' => $field, 'topics' => $all->filter(fn (SubjectArea $s) => $s->level > SubjectArea::FIELD && $this->fieldOf($s)?->is($field))->values()]),
        ]);
    }

    public function show(Request $request, string $slug, Topics $topics, Search $search, PersonCards $people, PublicationCards $publications): View
    {
        $subject = SubjectArea::query()->with('parent.parent.parent')->where('slug', $slug)->firstOrFail();
        abort_unless($topics->exists($subject), 404);

        $viewer = $request->user();
        $members = $search->find(new SearchQuery(EntityType::PERSON, facets: ['subject' => $slug], perPage: self::PEOPLE), $viewer);
        $works = $search->find(new SearchQuery(EntityType::PUBLICATION, facets: ['subject' => $slug], perPage: self::PUBLICATIONS, newestFirst: true), $viewer);
        $all = $topics->all()->keyBy('id');

        return view('search::topic', [
            'subject' => $subject,
            'above' => collect($this->above($subject))->filter(fn (SubjectArea $s) => $all->has($s->id)),
            'narrower' => $all->where('parent_id', $subject->id)->values(),
            'members' => $members,
            'people' => $people->for($members->getCollection(), Audience::of($viewer)),
            'works' => $works,
            'publications' => $publications->for($works->getCollection(), $viewer),
        ]);
    }

    private function fieldOf(SubjectArea $subject): ?SubjectArea
    {
        return $this->above($subject)[0] ?? null;
    }

    /** @return array<int, SubjectArea> broadest first, without the domain */
    private function above(SubjectArea $subject): array
    {
        $above = [];
        for ($s = $subject->parent; $s !== null && $s->level >= SubjectArea::FIELD; $s = $s->parent) {
            array_unshift($above, $s);
        }

        return $above;
    }
}
