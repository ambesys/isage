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
 * One scholarly work. With a DOI, the details come from a registry. Without
 * one, a member typed them, and the record belongs to that member alone.
 *
 * @property int $id
 * @property string $ulid
 * @property string $short_id
 * @property string $slug
 * @property string|null $doi
 * @property string|null $url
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
 * @property int|null $citations
 * @property Carbon|null $citations_checked_at
 */
class Publication extends Model
{
    use HasPublicUlid;

    public const TYPES = [
        'journal_article' => 'Journal article', 'conference_paper' => 'Conference paper', 'proceedings' => 'Conference proceedings',
        'book' => 'Book', 'book_chapter' => 'Book chapter', 'report' => 'Report', 'thesis' => 'Thesis', 'preprint' => 'Preprint',
        'dataset' => 'Dataset', 'software' => 'Software', 'other' => 'Other publication',
    ];

    /** The source of records that a member typed. */
    public const TYPED = 'member';

    protected $fillable = [
        'slug', 'doi', 'url', 'source', 'type', 'title', 'container', 'publisher', 'year', 'published_on', 'volume', 'issue', 'pages',
        'language', 'license', 'license_url', 'is_retracted', 'role', 'synced_at',
    ];

    protected function casts(): array
    {
        return ['published_on' => 'date', 'is_retracted' => 'boolean', 'synced_at' => 'datetime', 'citations_checked_at' => 'datetime'];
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

    public function isTyped(): bool
    {
        return $this->doi === null;
    }

    public function doiUrl(): ?string
    {
        return $this->doi === null ? null : Doi::url($this->doi);
    }

    /** Where to read it. A typed record may have no address. */
    public function link(): ?string
    {
        return $this->doiUrl() ?? $this->url;
    }

    /** The length of the database column. */
    private const SLUG_LENGTH = 100;

    public static function slugFor(string $title): string
    {
        $slug = Str::slug(Str::words($title, 12, ''));
        if (strlen($slug) > self::SLUG_LENGTH) { // twelve long words; end at a whole word when there is one
            $cut = substr($slug, 0, self::SLUG_LENGTH + 1);
            $slug = substr($slug, 0, strrpos($cut, '-') ?: self::SLUG_LENGTH);
        }

        return $slug ?: 'publication';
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
