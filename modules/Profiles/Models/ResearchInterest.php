<?php

namespace Modules\Profiles\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 */
class ResearchInterest extends Model
{
    protected $fillable = ['name', 'slug', 'usage_count'];

    public static function findOrCreateByName(string $name): self
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));
        $slug = Str::slug(Str::transliterate($name)) ?: Str::lower((string) Str::ulid());

        return static::query()->firstOrCreate(['slug' => $slug], ['name' => $name]);
    }
}
