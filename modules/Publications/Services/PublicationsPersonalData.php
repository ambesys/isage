<?php

namespace Modules\Publications\Services;

use Illuminate\Support\Facades\DB;
use Modules\Publications\Actions\Authorship;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationClaim;
use Modules\Publications\Models\PublicationReport;
use Modules\Shared\Contracts\PersonalDataContributor;

class PublicationsPersonalData implements PersonalDataContributor
{
    public function __construct(private readonly Authorship $authorship) {}

    public function key(): string
    {
        return 'publications';
    }

    public function export(int $userId): array
    {
        return ['publications' => PublicationClaim::query()->with(['publication.authors', 'author'])->where('user_id', $userId)->get()->map(fn (PublicationClaim $c) => [
            'doi' => $c->publication->doi, 'title' => $c->publication->title, 'typed_by_you' => $c->publication->isTyped() ? $c->publication->only(['type', 'container', 'publisher', 'year', 'volume', 'issue', 'pages', 'url']) + ['authors' => $c->publication->authors->pluck('name')->all()] : null, 'listed_as' => $c->author->name, 'status' => $c->status, 'added_at' => $c->created_at->toIso8601String(),
        ])->all(), 'reports' => PublicationReport::query()->with('publication')->where('reporter_user_id', $userId)->get()->map(fn (PublicationReport $r) => [
            'doi' => $r->publication->doi, 'kind' => $r->kind, 'message' => $r->message, 'status' => $r->status, 'sent_at' => $r->created_at->toIso8601String(),
        ])->all(), 'not_mine' => DB::table('publication_dismissals')->where('user_id', $userId)->pluck('doi')->all()];
    }

    public function files(int $userId): array
    {
        return [];
    }

    public function anonymise(int $userId): void
    {
        $publications = PublicationClaim::query()->where('user_id', $userId)->pluck('publication_id');
        $confirmed = PublicationClaim::query()->where('user_id', $userId)->whereNotNull('confirmed_author_id')->pluck('confirmed_author_id');
        PublicationClaim::query()->where('user_id', $userId)->get()->each->delete(); // one by one, so search hears of it
        PublicationReport::query()->where('reporter_user_id', $userId)->delete();
        DB::table('publication_dismissals')->where('user_id', $userId)->delete();
        $confirmed->each(fn (int $authorId) => $this->authorship->release($authorId));
        Publication::query()->whereIn('id', $publications)->whereDoesntHave('claims')->get()->each->delete();
    }
}
