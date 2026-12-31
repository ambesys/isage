<?php

namespace Modules\Profiles\Services;

use Illuminate\Support\Facades\DB;
use Modules\Profiles\Contracts\ClaimBadges;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\ProfileItem;
use Modules\Profiles\Support\ProfileSections;

/**
 * The lists of entries on the Edit profile tabs. Always the member's own.
 */
class ProfileEditor
{
    /** Sections whose entries can be checked, and the kind of check (Modules\Verification\Enums\ClaimType). */
    public const CHECKS = ['affiliations' => 'affiliation', 'experience' => 'appointment', 'qualifications' => 'degree', 'certifications' => 'professional_cert'];

    public function __construct(private readonly ProfileItems $items, private readonly ClaimBadges $badges, private readonly ProfileCompleteness $completeness) {}

    /**
     * @param  list<string>  $sections
     * @return list<array<string, mixed>>
     */
    public function sections(IndividualProfile $profile, array $sections): array
    {
        return array_map(function (string $section) use ($profile): array {
            $definition = ProfileSections::items()[$section];
            $items = $definition['model']::query()->where('user_id', $profile->user_id)->orderBy('sort_order')->orderByDesc('id')->get();
            $badges = isset(self::CHECKS[$section]) ? $this->badges->forItems($section, $items->modelKeys()) : [];

            return [
                'key' => $section,
                'title' => ProfileSections::SECTIONS[$section],
                'itemLabel' => $definition['label'],
                'help' => $definition['help'] ?? null,
                'fields' => $definition['fields'],
                'quick' => $definition['quick'] ?? null,
                'visibility' => ProfileSections::isShown($section) ? $profile->visibilityFor($section)->label() : null,
                'check' => self::CHECKS[$section] ?? null,
                'items' => $items->map(fn (ProfileItem $item) => $this->items->toForm($item, $section) + ['badges' => $badges[$item->getKey()] ?? []])->values()->all(),
            ];
        }, $sections);
    }

    /**
     * The list on the left of Edit profile: every tab with its parts. "count" is the number of entries.
     *
     * @return list<array{label: string, href: string, items: list<array{label: string, href: string, count: ?int}>}>
     */
    public function navigation(IndividualProfile $profile): array
    {
        $query = DB::query();
        foreach (ProfileSections::items() as $section => $definition) {
            $query->selectSub($definition['model']::query()->selectRaw('count(*)')->where('user_id', $profile->user_id), $section);
        }
        $counts = (array) $query->first();
        $item = fn (string $section, ?string $label = null): array => ['label' => $label ?? ProfileSections::SECTIONS[$section], 'href' => ProfileSections::editUrl($section), 'count' => isset($counts[$section]) ? (int) $counts[$section] : null];
        $basics = fn (string $label, string $id): array => ['label' => $label, 'href' => '/app/profile/basics#h-'.$id, 'count' => null];

        return [
            ['label' => 'Basics', 'href' => '/app/profile/basics', 'items' => [
                $basics('Photo', 'photo'), $basics('Name', 'name'), $basics('Headline and about', 'basics'), $basics('Profile address', 'address'),
                $item('roles'), $item('subjects'), $item('interests'), ...(empty($counts['contact']) ? [] : [$item('contact')]),
            ]],
            ['label' => 'Affiliations', 'href' => '/app/profile/affiliations', 'items' => array_map($item, ProfileSections::TABS['affiliations'])],
            ['label' => 'Linked IDs', 'href' => '/app/profile/linked-ids', 'items' => []],
            ['label' => 'Publications', 'href' => '/app/profile/publications', 'items' => array_map($item, ProfileSections::TABS['publications'])],
            ['label' => 'Visibility', 'href' => '/app/profile/visibility', 'items' => []],
            ['label' => 'Verification', 'href' => '/app/profile/verification', 'items' => []],
        ];
    }

    /**
     * Shown beside every tab. Only the member sees it.
     *
     * @return array{score: int, missing: list<array<string, mixed>>}
     */
    public function progress(IndividualProfile $profile): array
    {
        $checklist = collect($this->completeness->checklist($profile));

        return [
            'score' => (int) min(100, $checklist->where('done', true)->sum('weight')),
            'missing' => $checklist->where('done', false)->map(fn (array $item) => ['label' => $item['label'], 'href' => $item['href']])->values()->all(),
        ];
    }
}
