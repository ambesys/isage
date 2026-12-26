<?php

namespace Modules\Publications\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Integrations\Models\SubjectArea;
use Modules\Profiles\Contracts\ClaimBadges;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationClaim;
use Modules\Publications\Seo\PublicationSeo;
use Modules\Publications\Services\PublicationMembers;

/**
 * Public page of a publication. It exists for people who may see it on at
 * least one profile, so it cannot reveal what a member keeps private.
 */
class PublicationPageController
{
    private const AUTHORS_SHOWN = 100;

    public function __invoke(Request $request, string $address, PublicationMembers $members, ClaimBadges $badges, PublicationSeo $seo): View|RedirectResponse
    {
        $publication = Publication::query()->where('short_id', explode('-', $address)[0])->firstOrFail();

        $visible = $members->visibleTo($publication, $request->user());
        abort_if($visible->isEmpty(), 404);
        $marks = $badges->forItems('publications', $visible->pluck('id')->all());

        if ($address !== "{$publication->short_id}-{$publication->slug}") {
            return redirect($publication->publicUrl(), 301);
        }

        $authors = $publication->authors()->limit(self::AUTHORS_SHOWN)->pluck('name');
        $moreAuthors = max(0, $publication->authors()->count() - self::AUTHORS_SHOWN);

        return view('publications::show', [
            // Always what a visitor may see, whoever is looking.
            'seo' => $seo->describe($publication, $authors, $moreAuthors, $members->visibleTo($publication, null)),
            'publication' => $publication,
            'subjects' => $publication->subjects()->with('parent.parent.parent')->get()->map(fn (SubjectArea $s) => $s->option()),
            'authors' => $authors,
            'moreAuthors' => $moreAuthors,
            'members' => $visible->map(fn (PublicationClaim $c) => [
                'name' => $c->profile->display_name, 'url' => $c->profile->publicUrl(), 'listed_as' => $c->author->name, 'badges' => $marks[$c->id] ?? [],
            ]),
            'robots' => $members->indexable($publication) ? null : 'noindex,follow',
        ]);
    }
}
