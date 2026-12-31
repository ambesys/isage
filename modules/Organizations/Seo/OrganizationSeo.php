<?php

namespace Modules\Organizations\Seo;

use Illuminate\Support\Str;
use Modules\Integrations\Models\LinkedIdentifier;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Organizations\Models\Organization;
use Modules\Shared\Support\JsonLd;

class OrganizationSeo
{
    private const PUBLISHERS = ['journal_publisher', 'publishing_house'];

    private const CHECKED = ['verified', 'staff_reviewed'];

    /** Unclaimed pages never (D6). Journals and publishers once claimed, all others once verified. */
    public function indexable(Organization $organization): bool
    {
        return $organization->isPublic() && ! $organization->is_demo && $organization->isClaimed()
            && ($organization->verification_status === 'verified' || in_array($organization->type->code, ['academic_journal', ...self::PUBLISHERS], true));
    }

    /** @return array{title: string, description: string, image: string|null, trail: array<string, string>, jsonLd: array<int, array<string, mixed>>} */
    public function describe(Organization $organization): array
    {
        $type = $organization->type;
        $place = implode(', ', array_filter([$organization->city, $organization->countryName()]));
        $url = route('organizations.show', $organization->slug);
        $isJournal = $type->code === 'academic_journal';
        [$list, $path] = match (true) {
            $isJournal => ['Journals', '/journals'],
            in_array($type->code, self::PUBLISHERS, true) => ['Publishers', '/publishers'],
            default => ['Organizations', '/organizations'],
        };
        $trail = ['Home' => url('/'), $list => url($path), $organization->official_name => $url];

        $types = IdentifierTypes::organization($type->code);
        $checked = $organization->identifiers()->whereIn('status', self::CHECKED)->get()->filter(fn (LinkedIdentifier $i) => $types->has($i->type));
        $node = [
            '@type' => $isJournal ? 'Periodical' : $type->schema_org_type,
            '@id' => $url,
            'name' => $organization->official_name,
            'alternateName' => $organization->short_name,
            'url' => $url,
            'description' => $organization->description ? Str::limit($organization->description, 500) : null,
            'sameAs' => $checked->map(fn (LinkedIdentifier $i) => $types->url($i->type, $i->value))->filter()->values()->all(),
        ];
        $node += $isJournal ? [
            'issn' => $checked->filter(fn (LinkedIdentifier $i) => str_starts_with($i->type, 'issn'))->pluck('value')->values()->all(),
        ] : [
            'logo' => $organization->logo?->url(),
            'address' => ['@type' => 'PostalAddress', 'addressLocality' => $organization->city, 'addressCountry' => $organization->country_code],
        ];

        return [
            // The place keeps apart institutions with the same name.
            'title' => Str::limit($organization->official_name, 90).' – '.$type->name.($place !== '' ? ', '.$place : ''),
            'description' => Str::limit(trim($organization->official_name.': '.$type->name.($place !== '' ? ' in '.$place : '').'. '.Str::squish((string) $organization->description)), 200),
            'image' => $organization->logo?->url(),
            'trail' => $trail,
            'jsonLd' => [$node, JsonLd::breadcrumbs($trail)],
        ];
    }
}
