<?php

namespace Modules\Platform\Services;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Slug generation (transliterated, reserved-word aware) and slug history so
 * old URLs can permanently redirect (PRD 10.2).
 */
class Slugs
{
    public function isReserved(string $slug): bool
    {
        return in_array(Str::lower($slug), config('platform.reserved_slugs', []), true);
    }

    /**
     * @param  Closure(string): bool  $exists
     */
    public function unique(string $source, Closure $exists, int $maxLength = 60): string
    {
        $base = Str::slug(Str::transliterate($source)) ?: 'member';
        $base = trim(Str::limit($base, $maxLength, ''), '-');

        if ($this->isReserved($base)) {
            $base .= '-1';
        }

        $candidate = $base;
        $n = 2;
        while ($exists($candidate) || $this->isReserved($candidate) || $this->wasUsed($candidate)) {
            $candidate = $base.'-'.$n++;
        }

        return $candidate;
    }

    public function remember(Model $model, string $oldSlug): void
    {
        DB::table('slug_history')->insertOrIgnore([
            'sluggable_type' => $model->getMorphClass(),
            'sluggable_id' => $model->getKey(),
            'old_slug' => $oldSlug,
            'created_at' => now(),
        ]);
    }

    /** Old addresses of one model now lead to another (merged pages). */
    public function reassign(Model $from, Model $to): void
    {
        DB::table('slug_history')->where('sluggable_type', $from->getMorphClass())->where('sluggable_id', $from->getKey())
            ->update(['sluggable_id' => $to->getKey()]);
    }

    /** ID of the model that previously used this slug, if any. */
    public function resolveOld(string $morphClass, string $slug): ?int
    {
        $id = DB::table('slug_history')
            ->where('sluggable_type', $morphClass)
            ->where('old_slug', $slug)
            ->value('sluggable_id');

        return $id === null ? null : (int) $id;
    }

    private function wasUsed(string $slug): bool
    {
        // Old slugs are never handed to someone else: that would hijack redirects.
        return DB::table('slug_history')->where('old_slug', $slug)->exists();
    }
}
