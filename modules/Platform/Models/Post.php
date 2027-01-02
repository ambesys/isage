<?php

namespace Modules\Platform\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A blog post. "happened_on" is the day it is about and decides the order;
 * "published_at" is when it really appeared, and is never changed to an earlier day.
 *
 * @property int $id
 * @property string $slug
 * @property string $title
 * @property string $summary
 * @property string $body
 * @property Carbon $happened_on
 * @property Carbon|null $published_at
 * @property Carbon|null $updated_at
 */
class Post extends Model
{
    protected $fillable = ['slug', 'title', 'summary', 'body', 'happened_on', 'published_at'];

    protected function casts(): array
    {
        return ['happened_on' => 'date', 'published_at' => 'datetime'];
    }

    /** @param  Builder<Post>  $query */
    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    /** @param  Builder<Post>  $query */
    public function scopeNewest(Builder $query): void
    {
        $query->orderByDesc('happened_on')->orderByDesc('id');
    }

    /** Readers are told when a post was written later than the day it is about. */
    public function writtenLater(): bool
    {
        return $this->published_at !== null && $this->published_at->toDateString() > $this->happened_on->toDateString();
    }
}
