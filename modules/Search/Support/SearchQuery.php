<?php

namespace Modules\Search\Support;

final class SearchQuery
{
    /**
     * @param  array<int, string>  $kinds  organization or publication types; empty for all
     * @param  array<string, string|array<int, string>>  $facets  each one must match; in a list, one value is enough
     * @param  array<int, int>  $without  entity IDs to leave out
     */
    public function __construct(
        public readonly string $type,
        public readonly string $text = '',
        public readonly array $kinds = [],
        public readonly ?string $country = null,
        public readonly ?int $year = null,
        public readonly array $facets = [],
        public readonly int $page = 1,
        public readonly int $perPage = 20,
        public readonly bool $newestFirst = false,
        public readonly array $without = [],
    ) {}

    /** @param array<int, int> $ids */
    public function except(array $ids): self
    {
        return new self($this->type, $this->text, $this->kinds, $this->country, $this->year, $this->facets, $this->page, $this->perPage, $this->newestFirst, [...$this->without, ...$ids]);
    }
}
