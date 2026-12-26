<?php

namespace Modules\Integrations\Subjects;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\Integrations\Models\SubjectArea;
use RuntimeException;

/**
 * The subject list comes with the code, from a file of OpenAlex data (CC0).
 * Choosing a subject therefore never needs a request to another service.
 */
class SubjectDirectory
{
    private const FILE = __DIR__.'/../resources/data/openalex-subjects.json';

    /** Safe to repeat: entries keep their ID and address, and entries that are gone can no longer be chosen. */
    public function load(): int
    {
        /** @var array<int, array{0: string, 1: int, 2: string|null, 3: string}> $rows */
        $rows = json_decode((string) file_get_contents(self::FILE), true, flags: JSON_THROW_ON_ERROR);
        if ($rows === []) {
            throw new RuntimeException('The subject file is empty.');
        }

        $slugs = SubjectArea::query()->pluck('slug', 'source_record_id')->all();
        $taken = array_flip($slugs);
        foreach (collect($rows)->groupBy(fn (array $row): int => $row[1])->sortKeys() as $level) {
            $ids = SubjectArea::query()->pluck('id', 'source_record_id');
            foreach ($level->chunk(500) as $chunk) {
                $values = [];
                foreach ($chunk as [$source, $depth, $parent, $name]) {
                    if (! isset($slugs[$source])) {
                        $slug = Str::slug($name);
                        $slug = $slug === '' || isset($taken[$slug]) ? trim($slug.'-'.Str::slug($source), '-') : $slug;
                        $taken[$slug] = true;
                        $slugs[$source] = $slug;
                    }
                    $values[] = [
                        'source_record_id' => $source, 'level' => $depth, 'parent_id' => $parent === null ? null : $ids[$parent],
                        'name' => mb_ucfirst($name), 'slug' => $slugs[$source], 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                    ];
                }
                SubjectArea::query()->upsert($values, ['source_record_id'], ['level', 'parent_id', 'name', 'is_active', 'updated_at']);
            }
        }

        $current = array_flip(array_column($rows, 0));
        SubjectArea::query()->where('is_active', true)->pluck('id', 'source_record_id')->diffKeys($current)->chunk(500)
            ->each(fn (Collection $ids) => SubjectArea::query()->whereIn('id', $ids)->update(['is_active' => false]));

        return count($rows);
    }

    /** @return Collection<int, SubjectArea> every word must appear; broad subjects come first */
    public function search(string $input, int $limit = 15): Collection
    {
        $words = array_slice(preg_split('/\s+/u', trim($input), flags: PREG_SPLIT_NO_EMPTY) ?: [], 0, 6);
        if (mb_strlen(implode('', $words)) < 2) {
            return collect();
        }

        $query = SubjectArea::query()->with('parent.parent.parent')->where('is_active', true)->where('level', '>=', SubjectArea::FIELD);
        foreach ($words as $word) {
            $query->whereLike('name', '%'.addcslashes($word, '%_\\').'%');
        }

        return $query->orderBy('level')->orderBy('name')->limit($limit)->get()->toBase();
    }
}
