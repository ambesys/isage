<?php

namespace Modules\Publications\Services;

use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationClaim;
use Modules\Shared\Contracts\PersonalDataContributor;

class PublicationsPersonalData implements PersonalDataContributor
{
    public function key(): string
    {
        return 'publications';
    }

    public function export(int $userId): array
    {
        return ['publications' => PublicationClaim::query()->with(['publication', 'author'])->where('user_id', $userId)->get()->map(fn (PublicationClaim $c) => [
            'doi' => $c->publication->doi, 'title' => $c->publication->title, 'listed_as' => $c->author->name, 'status' => $c->status, 'added_at' => $c->created_at->toIso8601String(),
        ])->all()];
    }

    public function files(int $userId): array
    {
        return [];
    }

    public function anonymise(int $userId): void
    {
        $publications = PublicationClaim::query()->where('user_id', $userId)->pluck('publication_id');
        PublicationClaim::query()->where('user_id', $userId)->delete();
        Publication::query()->whereIn('id', $publications)->whereDoesntHave('claims')->delete();
    }
}
