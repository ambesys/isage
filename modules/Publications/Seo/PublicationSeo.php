<?php

namespace Modules\Publications\Seo;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\Publications\Models\Publication;
use Modules\Publications\Models\PublicationClaim;
use Modules\Shared\Support\JsonLd;

class PublicationSeo
{
    /** Publication type => Schema.org type. Anything else is a CreativeWork. */
    private const TYPES = [
        'journal_article' => 'ScholarlyArticle', 'conference_paper' => 'ScholarlyArticle', 'preprint' => 'ScholarlyArticle', 'proceedings' => 'Book',
        'book' => 'Book', 'book_chapter' => 'Chapter', 'report' => 'Report', 'thesis' => 'Thesis', 'dataset' => 'Dataset', 'software' => 'SoftwareSourceCode',
    ];

    /**
     * @param  Collection<int, string>  $authors
     * @param  Collection<int, PublicationClaim>  $claims  that a visitor may see, with the profile loaded
     * @return array{title: string, description: string, trail: array<string, string>, jsonLd: array<int, array<string, mixed>>}
     */
    public function describe(Publication $publication, Collection $authors, int $moreAuthors, Collection $claims): array
    {
        $url = $publication->publicUrl();
        $year = $publication->year ? (string) $publication->year : null;
        // Only authors that staff confirmed are tied to a profile.
        $confirmed = $claims->where('status', 'confirmed')->mapWithKeys(fn (PublicationClaim $c) => [$c->author->name => $c->profile->publicUrl()]);
        $by = $authors->take(3)->implode(', ').($authors->count() + $moreAuthors > 3 ? ' and others' : '');
        $trail = ['Home' => url('/')] + (page_exists('/publications') ? ['Publications' => url('/publications')] : []) + [Str::limit($publication->title, 60) => $url];
        $people = $authors->map(fn (string $name) => ['@type' => 'Person', 'name' => $name, 'url' => $confirmed->get($name)])->all();
        $type = self::TYPES[$publication->type] ?? 'CreativeWork';

        return [
            'title' => Str::limit($publication->title, 90).($year ? " ({$year})" : ''),
            'description' => Str::limit(implode('. ', array_filter([$publication->typeLabel().($by !== '' ? " by {$by}" : ''), $publication->citationPlace(), $year, $publication->is_retracted ? 'Retracted' : null])).'.', 200),
            'trail' => $trail,
            'jsonLd' => [[
                '@type' => $type,
                '@id' => $url,
                'url' => $url,
                'name' => $publication->title,
                'headline' => $type === 'ScholarlyArticle' ? Str::limit($publication->title, 107) : null,
                ($publication->role === 'editor' ? 'editor' : 'author') => $people,
                'datePublished' => $publication->published_on?->toDateString() ?? $year,
                'publisher' => $publication->publisher ? ['@type' => 'Organization', 'name' => $publication->publisher] : null,
                'isPartOf' => $publication->container && in_array($publication->type, ['journal_article', 'conference_paper', 'book_chapter'], true)
                    ? ['@type' => ['journal_article' => 'Periodical', 'book_chapter' => 'Book'][$publication->type] ?? 'CreativeWork', 'name' => $publication->container] : null,
                'identifier' => $publication->doi ? ['@type' => 'PropertyValue', 'propertyID' => 'DOI', 'value' => $publication->doi] : null,
                'sameAs' => $publication->doi ? $publication->doiUrl() : null,
                'license' => $publication->license_url,
                'inLanguage' => $publication->language,
                'creativeWorkStatus' => $publication->is_retracted ? 'Retracted' : null,
            ], JsonLd::breadcrumbs($trail)],
        ];
    }
}
