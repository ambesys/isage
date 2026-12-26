<?php

namespace Modules\Publications\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfileVisibility;
use Modules\Profiles\Support\ViewerContext;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationClaim;

/**
 * Public page of a publication. It exists for people who may see it on at
 * least one profile, so it cannot reveal what a member keeps private.
 */
class PublicationPageController
{
    private const AUTHORS_SHOWN = 100;

    public function __invoke(Request $request, string $address, ProfileVisibility $visibility): View|RedirectResponse
    {
        $publication = Publication::query()->where('short_id', explode('-', $address)[0])->firstOrFail();

        $claims = $publication->claims()->with('author')->get();
        $profiles = IndividualProfile::query()->with('user')->whereIn('user_id', $claims->pluck('user_id'))->get()
            ->filter(fn (IndividualProfile $p) => $visibility->canViewSection(ViewerContext::for($request->user(), $p), $p, 'publications'))->keyBy('user_id');
        abort_if($profiles->isEmpty(), 404);

        if ($address !== "{$publication->short_id}-{$publication->slug}") {
            return redirect($publication->publicUrl(), 301);
        }

        return view('publications::show', [
            'publication' => $publication,
            'authors' => $publication->authors()->limit(self::AUTHORS_SHOWN)->pluck('name'),
            'moreAuthors' => max(0, $publication->authors()->count() - self::AUTHORS_SHOWN),
            'members' => $claims->filter(fn (PublicationClaim $c) => $profiles->has($c->user_id))->map(fn (PublicationClaim $c) => [
                'name' => $profiles[$c->user_id]->display_name, 'url' => $profiles[$c->user_id]->publicUrl(), 'listed_as' => $c->author->name,
            ])->values(),
            // Until authorship can be confirmed (story 8), search engines are told to leave these pages out.
            'robots' => 'noindex,follow',
        ]);
    }
}
