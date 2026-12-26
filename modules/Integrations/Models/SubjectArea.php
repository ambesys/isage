<?php

namespace Modules\Integrations\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry of OpenAlex's subject tree (D9): domain, field, subfield, topic.
 *
 * @property int $id
 * @property int|null $parent_id
 * @property int $level
 * @property string $name
 * @property string $slug
 * @property string $source_record_id
 * @property bool $is_active
 * @property-read SubjectArea|null $parent
 */
class SubjectArea extends Model
{
    public const FIELD = 2;

    public const SUBFIELD = 3;

    public const TOPIC = 4;

    protected $fillable = ['parent_id', 'level', 'name', 'slug', 'source_record_id', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<SubjectArea, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** What stands above it, for example "Computer Science › Information Systems". Domains are too broad to help. */
    public function path(): string
    {
        $names = [];
        for ($above = $this->parent; $above !== null && $above->level >= self::FIELD; $above = $above->parent) {
            array_unshift($names, $above->name);
        }

        return implode(' › ', $names);
    }

    /** @return array{slug: string, name: string, path: string} */
    public function option(): array
    {
        return ['slug' => $this->slug, 'name' => $this->name, 'path' => $this->path()];
    }
}
