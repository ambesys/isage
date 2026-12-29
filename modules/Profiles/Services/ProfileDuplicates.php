<?php

namespace Modules\Profiles\Services;

use Illuminate\Support\Str;
use Modules\Profiles\Models\ProfileItem;
use Modules\Profiles\Support\ProfileSections;

/**
 * Finds suggestions that look like an entry the member has already, or like
 * another suggestion. It only flags them: the member decides.
 *
 * @phpstan-import-type Item from ResumeReader
 */
class ProfileDuplicates
{
    public function __construct(private readonly ProfileItems $items) {}

    /**
     * Adds "duplicate" to every item: null, or the entry it looks like.
     *
     * @param  list<Item>  $found
     * @param  list<string>  $sections
     * @return list<array<string, mixed>>
     */
    public function flag(int $userId, array $found, array $sections): array
    {
        $seen = [];
        foreach ($sections as $section) {
            foreach (ProfileSections::model($section)::query()->where('user_id', $userId)->get() as $item) {
                /** @var ProfileItem $item */
                $data = $this->items->toForm($item, $section);
                $text = implode(' · ', array_filter([$data['summary']['title'], $data['summary']['subtitle'] ?? null, $data['summary']['meta'] ?? null]));
                $seen[] = ['section' => $section, 'data' => $data, 'on_profile' => true, 'text' => $text];
            }
        }

        $out = [];
        foreach ($found as $item) {
            $same = null;
            foreach ($seen as $other) {
                if ($this->alike($item, $other)) {
                    $same = ['on_profile' => $other['on_profile'], 'text' => $other['text']];
                    break;
                }
            }
            $out[] = $item + ['duplicate' => $same];
            $d = $item['data'];
            $seen[] = ['section' => $item['section'], 'data' => $d, 'on_profile' => false, 'text' => implode(' · ', array_filter([$this->title($d), $this->place($d)]))];
        }

        return $out;
    }

    /**
     * @param  array{section: string, data: array<string, mixed>, ...}  $a
     * @param  array{section: string, data: array<string, mixed>, ...}  $b
     */
    private function alike(array $a, array $b): bool
    {
        // A job can be listed as a current affiliation in one place and as experience in the other.
        $group = fn (string $section) => $section === 'affiliations' ? 'experience' : $section;
        if ($group($a['section']) !== $group($b['section'])) {
            return false;
        }
        [$x, $y] = [$a['data'], $b['data']];
        $sameTitle = $this->plain($this->title($x)) !== '' && $this->plain($this->title($x)) === $this->plain($this->title($y));
        $samePlace = $this->plain($this->place($x)) !== '' && $this->plain($this->place($x)) === $this->plain($this->place($y));
        // A date that one of them does not have cannot tell them apart.
        $sameTime = fn (string $key, int $length) => ($x[$key] ?? null) === null || ($y[$key] ?? null) === null || substr((string) $x[$key], 0, $length) === substr((string) $y[$key], 0, $length);

        return match ($group($a['section'])) {
            'experience' => $samePlace && (($sameTitle && $sameTime('start_date', 4)) || (($x['start_date'] ?? null) !== null && $x['start_date'] === ($y['start_date'] ?? null))),
            'qualifications' => $samePlace && $x['degree_level'] === $y['degree_level'] && $sameTime('end_year', 4) && ($sameTitle || $x['degree_level'] !== 'other'),
            'awards' => $sameTitle && $sameTime('year', 4),
            'links' => $x['type'] === $y['type'],
            default => $sameTitle,
        };
    }

    /** @param array<string, mixed> $data */
    private function title(array $data): string
    {
        return (string) ($data['position_title'] ?? $data['title'] ?? $data['degree_name'] ?? $data['name'] ?? $data['body_name'] ?? $data['type'] ?? '');
    }

    /** @param array<string, mixed> $data */
    private function place(array $data): string
    {
        return (string) ($data['organization']['name'] ?? $data['institution']['name'] ?? '');
    }

    /** Without case, accents, punctuation and a leading "The". */
    private function plain(string $text): string
    {
        $plain = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', Str::ascii(mb_strtolower($text)) ?: mb_strtolower($text)));

        return (string) preg_replace('/^the /', '', $plain);
    }
}
