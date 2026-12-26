<?php

namespace Modules\Profiles\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Integrations\Models\SubjectArea;

/** Up to five subjects from the shared list. The first is the main one. */
class ProfileSubjects
{
    public const MAX = 5;

    /** @return Collection<int, SubjectArea> */
    public static function for(int $userId): Collection
    {
        return SubjectArea::query()->with('parent.parent.parent')->join('profile_subjects', 'profile_subjects.subject_area_id', '=', 'subject_areas.id')
            ->where('profile_subjects.user_id', $userId)->orderBy('profile_subjects.sort_order')->select('subject_areas.*')->get()->toBase();
    }

    /** @param array<int, string> $slugs */
    public static function save(int $userId, array $slugs): void
    {
        $slugs = array_values(array_unique($slugs));
        $ids = SubjectArea::query()->whereIn('slug', $slugs)->where('level', '>=', SubjectArea::FIELD)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', DB::table('profile_subjects')->where('user_id', $userId)->select('subject_area_id')))
            ->pluck('id', 'slug');
        if ($ids->count() !== count($slugs)) {
            throw ValidationException::withMessages(['subjects' => 'Choose subjects from the list.']);
        }

        DB::transaction(function () use ($userId, $slugs, $ids): void {
            DB::table('profile_subjects')->where('user_id', $userId)->delete();
            DB::table('profile_subjects')->insert(array_map(fn (string $slug, int $i) => ['user_id' => $userId, 'subject_area_id' => $ids[$slug], 'sort_order' => $i], $slugs, array_keys($slugs)));
        });
    }
}
