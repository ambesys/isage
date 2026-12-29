<?php

namespace Modules\Profiles\Support;

use Modules\Identity\Enums\RoleGroup;

/** Icons of the public profile. Decoration only: the name is always next to them. */
final class ProfileIcons
{
    private const SECTIONS = [
        'about' => 'user-circle',
        'roles' => 'id',
        'affiliations' => 'building-bank',
        'publications' => 'books',
        'projects' => 'flask',
        'patents' => 'bulb',
        'theses' => 'notebook',
        'experience' => 'briefcase',
        'qualifications' => 'school',
        'certifications' => 'certificate',
        'awards' => 'award',
        'memberships' => 'users-group',
        'subjects' => 'tags',
        'interests' => 'microscope',
        'links' => 'link',
        'contact' => 'mail',
    ];

    private const LINKS = [
        'google_scholar' => 'school',
        'linkedin' => 'brand-linkedin',
        'github' => 'brand-github',
        'x' => 'brand-x',
        'bluesky' => 'brand-bluesky',
        'youtube' => 'brand-youtube',
        'facebook' => 'brand-facebook',
        'instagram' => 'brand-instagram',
        'website' => 'world',
        'orcid' => 'id',
        'email' => 'mail',
        'phone' => 'phone',
        'office' => 'map-pin',
    ];

    /** Services without an icon in our open-licence set. */
    private const LETTERS = ['scopus' => 'Sc', 'researcherid' => 'WoS', 'researchgate' => 'RG', 'academia' => 'A', 'vidwan' => 'V'];

    public static function section(string $key): string
    {
        return self::SECTIONS[$key] ?? 'file-text';
    }

    public static function role(RoleGroup $group): string
    {
        return match ($group) {
            RoleGroup::Researcher => 'microscope',
            RoleGroup::Educator => 'presentation',
            RoleGroup::Editorial => 'writing',
            RoleGroup::Student => 'school',
            RoleGroup::Other => 'user',
        };
    }

    /** @return array{name: string|null, letters: string|null} */
    public static function link(string $type): array
    {
        $letters = self::LETTERS[$type] ?? null;

        return ['name' => $letters === null ? (self::LINKS[$type] ?? 'link') : null, 'letters' => $letters];
    }
}
