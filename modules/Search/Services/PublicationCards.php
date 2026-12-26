<?php

namespace Modules\Search\Services;

use Illuminate\Support\Collection;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationAuthor;

/**
 * What a directory shows of each publication. It does not say which members
 * list it: some of them left the member directories.
 */
class PublicationCards
{
    private const AUTHORS = 6;

    /**
     * @param  Collection<int, covariant \Illuminate\Database\Eloquent\Model>  $publications
     * @return Collection<int, array{title: string, url: string, about: string, authors: string, place: string, licence: string|null, doi: string|null, typed: bool, retracted: bool}>
     */
    public function for(Collection $publications): Collection
    {
        $publications = $publications->filter(fn ($p) => $p instanceof Publication)->values();
        $ids = $publications->pluck('id')->all();
        $authors = PublicationAuthor::query()->whereIn('publication_id', $ids)->where('position', '<=', self::AUTHORS)->orderBy('position')->get(['publication_id', 'name'])->groupBy('publication_id');
        $totals = PublicationAuthor::query()->whereIn('publication_id', $ids)->groupBy('publication_id')->selectRaw('publication_id, count(*) as total')->toBase()->pluck('total', 'publication_id');

        return $publications->map(function (Publication $p) use ($authors, $totals): array {
            $names = $authors->get($p->id)?->pluck('name')->all() ?? [];
            $more = (int) ($totals[$p->id] ?? 0) - count($names);

            return [
                'title' => $p->title,
                'url' => $p->publicUrl(),
                'about' => implode(' · ', array_filter([$p->typeLabel(), $p->year])),
                'authors' => ($p->role === 'editor' && $names !== [] ? 'Edited by ' : '').implode(', ', $names).($more > 0 ? ' and '.number_format($more).' more' : ''),
                'place' => $p->citationPlace(),
                'licence' => $p->license,
                'doi' => $p->doi,
                'typed' => $p->isTyped(),
                'retracted' => $p->is_retracted,
            ];
        });
    }
}
