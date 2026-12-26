<?php

namespace Modules\Publications\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Integrations\Models\SubjectArea;
use Modules\Integrations\Support\Doi;
use Modules\Shared\Concerns\HasPublicUlid;

/**
 * One scholarly work, identified by its DOI. Details come from a registry.
 *
 * @property int $id
 * @property string $ulid
 * @property string $short_id
 * @property string $slug
 * @property string $doi
 * @property string $source
 * @property string $type
 * @property string $title
 * @property string|null $container
 * @property string|null $publisher
 * @property int|null $year
 * @property Carbon|null $published_on
 * @property string|null $volume
 * @property string|null $issue
 * @property string|null $pages
 * @property string|null $language
 * @property string|null $license
 * @property string|null $license_url
 * @property bool $is_retracted
 * @property string $role
 * @property Carbon $synced_at
 */
class Publication extends Model
{
    use HasPublicUlid;

    public const TYPES = [
        'journal_article' => 'Journal article', 'conference_paper' => 'Conference paper', 'proceedings' => 'Conference proceedings',
        'book' => 'Book', 'book_chapter' => 'Book chapter', 'report' => 'Report', 'thesis' => 'Thesis', 'preprint' => 'Preprint',
        'dataset' => 'Dataset', 'software' => 'Software', 'other' => 'Other publication',
    ];

    protected $fillable = [
        'slug', 'doi', 'source', 'type', 'title', 'container', 'publisher', 'year', 'published_on', 'volume', 'issue', 'pages',
        'language', 'license', 'license_url', 'is_retracted', 'role', 'synced_at',
    ];

    protected function casts(): array
    {
        return ['published_on' => 'date', 'is_retracted' => 'boolean', 'synced_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $p) => $p->short_id ??= Str::lower(Str::random(10)));
    }

    /** @return HasMany<PublicationAuthor, $this> */
    public function authors(): HasMany
    {
        return $this->hasMany(PublicationAuthor::class)->orderBy('position');
    }

    /** @return HasMany<PublicationClaim, $this> */
    public function claims(): HasMany
    {
        return $this->hasMany(PublicationClaim::class);
    }

    /** @return BelongsToMany<SubjectArea, $this> */
    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(SubjectArea::class, 'publication_subjects')->orderByPivot('sort_order');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? self::TYPES['other'];
    }

    public function doiUrl(): string
    {
        return Doi::url($this->doi);
    }

    public function publicUrl(): string
    {
        return route('publications.show', "{$this->short_id}-{$this->slug}");
    }

    /** For example "PLOS ONE, 9(12), e115253". */
    public function citationPlace(): string
    {
        $issue = $this->volume ? $this->volume.($this->issue ? "({$this->issue})" : '') : $this->issue;

        return implode(', ', array_filter([$this->container ?? $this->publisher, $issue, $this->pages]));
    }
}
