<?php

namespace Modules\Search\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Modules\Integrations\Models\SubjectArea;
use Modules\Search\Contracts\SearchEngine;
use Modules\Search\Support\Audience;
use Modules\Search\Support\EntityType;
use Modules\Search\Support\SearchQuery;

/**
 * Subjects with enough public members and publications for a page of their own.
 * What members-only profiles add is not counted, so a page never hints at them.
 */
class Topics
{
    private const MINUTES = 10;

    private const MOST = 5000;

    public function __construct(private readonly SearchEngine $engine) {}

    public function exists(SubjectArea $subject): bool
    {
        return isset($this->sizes()[$subject->slug]);
    }

    public function any(): bool
    {
        return $this->sizes() !== [];
    }

    /** @return Collection<int, SubjectArea> sorted by name, with the parents loaded */
    public function all(): Collection
    {
        return SubjectArea::query()->with('parent.parent.parent')->whereIn('slug', array_map(strval(...), array_keys($this->sizes())))->orderBy('name')->get()->toBase();
    }

    /** @return array<int|string, int> slug => members and publications together */
    private function sizes(): array
    {
        $sizes = Cache::remember('topics.sizes', now()->addMinutes(self::MINUTES), function (): array {
            $sizes = [];
            foreach ([EntityType::PERSON, EntityType::PUBLICATION] as $type) {
                foreach ($this->engine->counts(new SearchQuery($type), Audience::EVERYONE, 'subject', self::MOST) as $slug => $n) {
                    $sizes[$slug] = ($sizes[$slug] ?? 0) + $n;
                }
            }

            return $sizes;
        });

        return array_filter($sizes, fn (int $n) => $n >= (int) settings('search.topic_min_items'));
    }
}
