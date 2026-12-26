<?php

namespace Modules\Search\Support;

final class SearchQuery
{
    public const FACETS = ['role', 'subject', 'organization'];

    /**
     * @param  array<int, string>  $kinds  organization or publication types; empty for all
     * @param  array<string, string>  $facets  each one must match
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
    ) {}
}
