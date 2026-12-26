<?php

namespace Modules\Search\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Identity\Models\User;
use Modules\Profiles\Contracts\BlockChecker;
use Modules\Search\Contracts\SearchEngine;
use Modules\Search\Jobs\RefreshSearchDocument;
use Modules\Search\Support\Audience;
use Modules\Search\Support\EntityType;
use Modules\Search\Support\SearchQuery;

/** The only way to search. Directories, the search page and the expert finder all use it. */
class Search
{
    public function __construct(private readonly SearchEngine $engine, private readonly SearchVisibility $visibility, private readonly BlockChecker $blocks) {}

    /** @return LengthAwarePaginator<int, covariant Model> */
    public function find(SearchQuery $query, ?User $viewer): LengthAwarePaginator
    {
        $audience = Audience::of($viewer);
        if ($viewer !== null && $query->type === EntityType::PERSON) {
            $query = $query->except($this->blocks->hiddenFrom($viewer->id));
        }
        $page = $this->engine->search($query, $audience);

        // Checked again now: a setting may have changed since the copy was made.
        $visible = $this->visibility->visible($query->type, $page['ids'], $audience);
        $outdated = array_values(array_filter($page['ids'], fn (int $id) => ! $visible->has($id)));
        foreach ($outdated as $id) {
            RefreshSearchDocument::dispatch($query->type, $id);
        }

        return new LengthAwarePaginator(
            collect($page['ids'])->map(fn (int $id) => $visible->get($id))->filter()->values(),
            max(0, $page['total'] - count($outdated)), $query->perPage, $query->page,
        );
    }
}
