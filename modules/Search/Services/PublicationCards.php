<?php

namespace Modules\Search\Services;

use Illuminate\Support\Collection;
use Modules\Identity\Models\User;
use Modules\Profiles\Contracts\BlockChecker;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationAuthor;
use Modules\Publications\Models\PublicationClaim;
use Modules\Publications\Services\PublicationMembers;
use Modules\Search\Support\Audience;

/**
 * What a directory shows of each publication. It names the members who list it,
 * except those who left the member directories.
 */
class PublicationCards
{
    private const AUTHORS = 6;

    public function __construct(private readonly PublicationMembers $members, private readonly BlockChecker $blocks) {}

    /**
     * @param  Collection<int, covariant \Illuminate\Database\Eloquent\Model>  $publications
     * @param  User|false|null  $viewer  only members whose publications they may see are named; false names nobody
     * @return Collection<int, array{title: string, url: string, about: string, authors: string, members: array<string, string>, place: string, licence: string|null, doi: string|null, typed: bool, retracted: bool}>
     */
    public function for(Collection $publications, User|false|null $viewer = false): Collection
    {
        $publications = $publications->filter(fn ($p) => $p instanceof Publication)->values();
        $ids = $publications->pluck('id')->all();
        $authors = PublicationAuthor::query()->whereIn('publication_id', $ids)->where('position', '<=', self::AUTHORS)->orderBy('position')->get(['publication_id', 'name'])->groupBy('publication_id');
        $totals = PublicationAuthor::query()->whereIn('publication_id', $ids)->groupBy('publication_id')->selectRaw('publication_id, count(*) as total')->toBase()->pluck('total', 'publication_id');

        $hidden = $viewer ? $this->blocks->hiddenFrom($viewer->id) : [];
        $members = $viewer === false ? collect() : $this->members->visibleInEach($publications, Audience::viewer(Audience::of($viewer)));

        return $publications->map(function (Publication $p) use ($authors, $totals, $members, $hidden): array {
            $names = $authors->get($p->id)?->pluck('name')->all() ?? [];
            $more = (int) ($totals[$p->id] ?? 0) - count($names);

            return [
                'title' => $p->title,
                'url' => $p->publicUrl(),
                'about' => implode(' · ', array_filter([$p->typeLabel(), $p->year])),
                'authors' => ($p->role === 'editor' && $names !== [] ? 'Edited by ' : '').implode(', ', $names).($more > 0 ? ' and '.number_format($more).' more' : ''),
                'members' => $this->names($members->get($p->id), $hidden),
                'place' => $p->citationPlace(),
                'licence' => $p->license,
                'doi' => $p->doi,
                'typed' => $p->isTyped(),
                'retracted' => $p->is_retracted,
            ];
        });
    }

    /**
     * @param  Collection<int, PublicationClaim>|null  $claims
     * @param  array<int, int>  $hidden
     * @return array<string, string> address of the profile => name
     */
    private function names(?Collection $claims, array $hidden): array
    {
        $names = [];
        foreach ($claims ?? [] as $claim) {
            if (! in_array($claim->user_id, $hidden, true) && $claim->profile->user->preferences->show_in_directories) {
                $names[$claim->profile->publicUrl()] = $claim->profile->titledName();
            }
        }

        return $names;
    }
}
