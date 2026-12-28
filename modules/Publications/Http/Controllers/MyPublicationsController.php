<?php

namespace Modules\Publications\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Models\User;
use Modules\Integrations\Registries\PublicationRegistry;
use Modules\Integrations\Registries\RegistryUnavailable;
use Modules\Integrations\Support\Doi;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Services\ProfileEditor;
use Modules\Profiles\Support\ProfileSections;
use Modules\Publications\Actions\ManagePublications;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationClaim;
use Modules\Publications\Services\MemberPublications;
use Modules\Publications\Services\PublicationSuggestions;
use Symfony\Component\Intl\Countries;

class MyPublicationsController
{
    public function index(Request $request, MemberPublications $publications, PublicationSuggestions $suggestions, ProfileEditor $editor): Response
    {
        $user = $request->user();
        $profile = IndividualProfile::query()->where('user_id', $user->id)->firstOrFail();

        $page = $publications->query($user->id)->paginate(50);
        $badges = $publications->badgesFor($page->getCollection()->pluck('id')->all());

        return Inertia::render('App/Publications/Index', [
            'publications' => $page->through(fn (PublicationClaim $claim) => ['ulid' => $claim->ulid, 'status' => $claim->status, 'note' => $claim->note] + $publications->summary($claim, $badges[$claim->id] ?? [])),
            'orcid' => $suggestions->orcid($user),
            'visibility' => $profile->visibilityFor('publications')->label(),
            'sections' => $editor->sections($profile, ProfileSections::TABS['publications']),
            'countries' => Countries::getNames(),
        ]);
    }

    /** Shows what the registry has. Nothing is stored until the member saves. */
    public function lookup(Request $request, PublicationRegistry $registry): JsonResponse
    {
        $input = $request->query('doi');
        $doi = is_string($input) ? Doi::normalise(mb_substr($input, 0, 500)) : null;
        if ($doi === null) {
            return response()->json(['status' => 'invalid']);
        }

        try {
            $record = $registry->find($doi);
        } catch (RegistryUnavailable) {
            return response()->json(['status' => 'unavailable']);
        }
        if ($record === null) {
            return response()->json(['status' => 'not_found']);
        }

        $publication = new Publication(collect($record)->except('authors')->all());

        return response()->json(['status' => 'found', 'publication' => [
            'doi' => $record['doi'], 'source' => $record['source'], 'title' => $record['title'], 'role' => $record['role'],
            'type' => $publication->typeLabel(), 'place' => $publication->citationPlace(), 'year' => $record['year'],
            'license' => $record['license'], 'retracted' => $record['is_retracted'],
            'authors' => array_map(fn (array $author) => ['name' => $author['name'], 'similar' => $this->similar($author['name'], $request->user())], $record['authors']),
            'mine' => PublicationClaim::query()->where('user_id', $request->user()->id)->whereRelation('publication', 'doi', $record['doi'])->exists(),
        ]]);
    }

    public function store(Request $request, ManagePublications $manage): RedirectResponse
    {
        $data = $request->validate([
            'doi' => ['required', 'string', 'max:500'],
            'author' => ['required', 'integer', 'min:0'],
            'author_name' => ['required', 'string', 'max:300'],
        ], ['author.required' => 'Choose your name in the author list.']);
        $claim = $manage->add($request->user(), $data['doi'], (int) $data['author'], $data['author_name']);

        return $claim->isHidden()
            ? back()->with('success', 'Publication added, but hidden. Another member is already confirmed as this author. If this is your work, ask us to check it.')
            : back()->with('success', 'Publication added to your profile.');
    }

    public function destroy(Request $request, PublicationClaim $claim, ManagePublications $manage): RedirectResponse
    {
        abort_unless($claim->user_id === $request->user()->id, 404);
        $manage->remove($request->user(), $claim);

        return back()->with('success', 'Publication removed from your profile.');
    }

    /** A hint that saves scrolling through a long list. It never chooses for the member. */
    private function similar(string $author, User $user): bool
    {
        $words = fn (string $name) => array_filter(preg_split('/[^a-z]+/', Str::lower(Str::ascii($name))) ?: [], fn (string $word) => strlen($word) > 2);

        return count(array_intersect($words($author), $words($user->name))) > 0;
    }
}
