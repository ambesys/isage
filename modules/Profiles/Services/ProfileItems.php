<?php

namespace Modules\Profiles\Services;

use BackedEnum;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Modules\Integrations\Support\IdentifierTypes;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Ror\OrganizationFromRor;
use Modules\Profiles\Models\IndividualProfile;
use Modules\Profiles\Models\ProfileItem;
use Modules\Profiles\Models\ProfileLink;
use Modules\Profiles\Rules\ContactValue;
use Modules\Profiles\Rules\IdentifierValue;
use Modules\Profiles\Support\PhoneNumber;
use Modules\Profiles\Support\ProfileIcons;
use Modules\Profiles\Support\ProfileSections;
use Symfony\Component\Intl\Countries;

/**
 * Generic behaviour for repeatable profile sections, driven entirely by the
 * field schema in ProfileSections: validation rules, persistence mapping,
 * editor serialisation and display summaries.
 */
class ProfileItems
{
    public function __construct(private readonly OrganizationFromRor $fromRor) {}

    /** @return array<string, mixed> */
    public function rules(string $section, ProfileItem $item): array
    {
        $rules = [];
        foreach (ProfileSections::items()[$section]['fields'] as $field) {
            $presence = ($field['required'] ?? false) ? 'required' : 'nullable';
            $name = $field['name'];

            $rules += match ($field['type']) {
                'text', 'textarea' => [$name => [$presence, 'string', 'max:'.($field['max'] ?? 255)]],
                'url' => [$name => [$presence, 'url:http,https', 'max:'.($field['max'] ?? 500)]],
                'identifier' => [$name => [$presence, 'string', 'max:'.($field['max'] ?? 500), new IdentifierValue($item)]],
                'contact' => [$name => [$presence, 'string', 'max:'.($field['max'] ?? 300), new ContactValue($this->country($item))]],
                'select' => [$name => [$presence, Rule::in(array_keys($field['options']))]],
                'month' => [$name => ['nullable', 'date_format:Y-m']],
                'year' => [$name => ['nullable', 'integer', 'min:1900', 'max:'.(now()->year + 10)]],
                'checkbox' => [$name => ['boolean']],
                'country' => [$name => ['nullable', Rule::in(Countries::getCountryCodes())]],
                'organization' => [
                    $name => [$presence, 'array'],
                    $name.'.name' => [$presence, 'string', 'max:300'],
                    $name.'.ulid' => ['nullable', 'string', 'size:26'],
                    $name.'.ror_id' => ['nullable', 'string', 'max:64'],
                ],
                default => throw new \LogicException("Unknown field type [{$field['type']}]"),
            };
        }

        return $rules;
    }

    /**
     * Field labels for error messages.
     *
     * @return array<string, string>
     */
    public function attributes(string $section): array
    {
        return array_column(ProfileSections::items()[$section]['fields'], 'label', 'name');
    }

    /**
     * Copy validated input onto the model according to the schema.
     *
     * @param  array<string, mixed>  $data
     */
    public function fill(ProfileItem $item, string $section, array $data): ProfileItem
    {
        foreach (ProfileSections::items()[$section]['fields'] as $field) {
            $name = $field['name'];
            $value = $data[$name] ?? null;

            switch ($field['type']) {
                case 'month':
                    $item->setAttribute($name, $value ? Carbon::createFromFormat('Y-m-d', $value.'-01')->startOfDay() : null);
                    break;
                case 'checkbox':
                    $item->setAttribute($name, (bool) $value);
                    break;
                case 'identifier':
                    $item->setAttribute($name, IdentifierTypes::person()->normalise((string) $data['type'], (string) $value));
                    break;
                case 'contact':
                    $item->setAttribute($name, $data['type'] === 'phone' ? PhoneNumber::normalise((string) $value, $this->country($item)) : trim((string) $value));
                    break;
                case 'organization':
                    $organization = match (true) {
                        ! empty($value['ulid']) => Organization::query()->public()->where('ulid', $value['ulid'])->first(),
                        ! empty($value['ror_id']) => $this->fromRor->handle($value['ror_id']),
                        default => null,
                    };
                    $item->setAttribute($field['columns']['id'], $organization?->id);
                    $item->setAttribute($field['columns']['text'], $organization ? null : (trim((string) ($value['name'] ?? '')) ?: null));
                    break;
                default:
                    $item->setAttribute($name, $value === '' ? null : $value);
            }
        }

        // An ongoing position has no end date.
        if ($item->getAttribute('is_current') && array_key_exists('end_date', $item->getAttributes())) {
            $item->setAttribute('end_date', null);
        }

        return $item;
    }

    /**
     * Whether unsaved changes alter what a check of this entry confirmed. A new
     * description does not, and neither does the end of a position.
     */
    public function changesMeaning(ProfileItem $item): bool
    {
        $changes = array_diff_key($item->getDirty(), ['description' => true]);
        if (! $item->getAttribute('is_current')) {
            unset($changes['is_current']);
        }
        if ($item->getOriginal('end_date') === null) {
            unset($changes['end_date']);
        }

        return $changes !== [];
    }

    /**
     * Editor representation (inverse of fill).
     *
     * @return array<string, mixed>
     */
    public function toForm(ProfileItem $item, string $section): array
    {
        $out = ['ulid' => $item->ulid];
        foreach (ProfileSections::items()[$section]['fields'] as $field) {
            $name = $field['name'];
            $out[$name] = match ($field['type']) {
                'month' => $item->getAttribute($name)?->format('Y-m'),
                'checkbox' => (bool) $item->getAttribute($name),
                'select' => ($value = $item->getAttribute($name)) instanceof BackedEnum ? $value->value : $value,
                'organization' => $this->organizationValue($item, $field),
                'contact' => $this->contactValue($item),
                default => $item->getAttribute($name),
            };
        }

        $summary = $this->summary($item, $section);
        if ($item instanceof ProfileLink) {
            // Only the member's own list says who can see each link.
            $summary['subtitle'] ??= $item->value;
            $summary['meta'] = $item->isHidden() ? 'Hidden. Another member proved that this iD is theirs.' : implode(' · ', array_filter([$summary['meta'], $item->visibility->label()]));
        }

        return $out + ['summary' => $summary];
    }

    /**
     * Human-readable summary for lists and the public profile.
     *
     * @return array{title: string, subtitle: ?string, meta: ?string, url?: ?string, icon?: array{name: string|null, letters: string|null}, linked_org?: ?array{name: string, slug: string}}
     */
    public function summary(ProfileItem $item, string $section): array
    {
        $v = fn (string $key) => $item->getAttribute($key);

        $period = fn ($start, $end, bool $current) => trim(
            ($start?->format('M Y') ?? '').(($start || $end || $current) ? ' – ' : '').($current ? 'Present' : ($end?->format('M Y') ?? '')),
            ' –'
        ) ?: null;

        $org = fn (string $idCol, string $textCol) => $v($idCol)
            ? Organization::query()->find($v($idCol))
            : null;

        return match ($section) {
            'affiliations' => (function () use ($v, $period, $org) {
                $o = $org('organization_id', 'organization_name_text');

                return [
                    'title' => $v('position_title'),
                    'subtitle' => trim(implode(', ', array_filter([$v('department'), ($o ? $o->official_name : null) ?? $v('organization_name_text')]))),
                    'meta' => $period($v('start_date'), $v('end_date'), (bool) $v('is_current')),
                    'linked_org' => $o && $o->isPublic() ? ['name' => $o->official_name, 'slug' => $o->slug] : null,
                ];
            })(),
            'experience' => (function () use ($v, $period, $org) {
                $o = $org('organization_id', 'organization_name_text');
                $type = ProfileSections::items()['experience']['fields'][0]['options'][$v('experience_type')] ?? null;

                return [
                    'title' => $v('title'),
                    'subtitle' => ($o ? $o->official_name : null) ?? $v('organization_name_text'),
                    'meta' => trim(implode(' · ', array_filter([$type, $period($v('start_date'), $v('end_date'), (bool) $v('is_current'))]))),
                    'linked_org' => $o && $o->isPublic() ? ['name' => $o->official_name, 'slug' => $o->slug] : null,
                    'body' => $v('description'),
                ];
            })(),
            'qualifications' => (function () use ($v, $org) {
                $o = $org('institution_id', 'institution_name_text');

                return [
                    'title' => trim($v('degree_name').($v('field_of_study') ? ', '.$v('field_of_study') : '')),
                    'subtitle' => ($o ? $o->official_name : null) ?? $v('institution_name_text'),
                    'meta' => trim(implode(' – ', array_filter([$v('start_year'), $v('end_year')]))) ?: null,
                    'linked_org' => $o && $o->isPublic() ? ['name' => $o->official_name, 'slug' => $o->slug] : null,
                    'body' => $v('thesis_title') ? 'Thesis: '.$v('thesis_title') : null,
                ];
            })(),
            'projects' => (function () use ($v, $period, $org) {
                $o = $org('organization_id', 'organization_name_text');

                return [
                    'title' => $v('title'),
                    'subtitle' => implode(', ', array_filter([$v('role'), ($o ? $o->official_name : null) ?? $v('organization_name_text')])) ?: null,
                    'meta' => implode(' · ', array_filter([$v('funder') ? 'Funded by '.$v('funder') : null, $period($v('start_date'), $v('end_date'), (bool) $v('is_current'))])) ?: null,
                    'linked_org' => $o && $o->isPublic() ? ['name' => $o->official_name, 'slug' => $o->slug] : null,
                    'url' => $v('url'),
                    'body' => $v('description'),
                ];
            })(),
            'patents' => [
                'title' => $v('title'),
                'subtitle' => implode(' ', array_filter([$v('office'), $v('number')])) ?: null,
                'meta' => implode(' · ', array_filter([$this->option($section, 'status', $v('status')), $v('year')])),
                'url' => $v('url'),
            ],
            'theses' => (function () use ($v, $org, $section) {
                $o = $org('institution_id', 'institution_name_text');

                return [
                    'title' => $v('title'),
                    'subtitle' => ($o ? $o->official_name : null) ?? $v('institution_name_text'),
                    'meta' => implode(' · ', array_filter([$this->option($section, 'degree_level', $v('degree_level')), $this->option($section, 'role', $v('role')), $v('is_current') ? 'In progress' : $v('year')])),
                    'linked_org' => $o && $o->isPublic() ? ['name' => $o->official_name, 'slug' => $o->slug] : null,
                ];
            })(),
            'certifications' => ['title' => $v('name'), 'subtitle' => $v('issuer'), 'meta' => $v('issued_on')?->format('M Y'), 'url' => $v('credential_url')],
            'awards' => ['title' => $v('title'), 'subtitle' => $v('awarding_body'), 'meta' => $v('year') ? (string) $v('year') : null, 'body' => $v('description')],
            'memberships' => ['title' => $v('body_name'), 'subtitle' => $v('membership_role'), 'meta' => $v('since_year') ? 'Since '.$v('since_year') : null],
            'links' => [
                'icon' => ProfileIcons::link($v('type')),
                'title' => $v('label') ?: (IdentifierTypes::person()->labels()[$v('type')] ?? $v('type')),
                // Shown by the component <x-orcid-id>, following ORCID's own display rules.
                'orcid' => $v('type') === 'orcid' ? ['value' => $v('value'), 'authenticated' => $v('status') === 'verified'] : null,
                'subtitle' => $v('type') === 'orcid' ? IdentifierTypes::person()->url('orcid', $v('value')) : null,
                'meta' => match (true) {
                    $v('type') === 'orcid' => $v('status') === 'verified' ? 'Authenticated' : 'Unauthenticated: typed, not proven by signing in at ORCID',
                    default => $v('status') === 'verified' ? 'Authenticated' : null,
                }, 'url' => IdentifierTypes::person()->url($v('type'), $v('value')),
            ],
            'contact' => ['icon' => ProfileIcons::link($v('type')), 'title' => $this->contactValue($item), 'subtitle' => ['email' => 'E-mail', 'phone' => 'Phone', 'office' => 'Office'][$v('type')] ?? $v('type'), 'meta' => null],
            default => ['title' => '', 'subtitle' => null, 'meta' => null],
        };
    }

    private function contactValue(ProfileItem $item): string
    {
        $value = (string) $item->getAttribute('value');

        return $item->getAttribute('type') === 'phone' ? PhoneNumber::display($value) : $value;
    }

    /** The country on the member's profile, for phone numbers without a country code. */
    private function country(ProfileItem $item): ?string
    {
        return IndividualProfile::query()->where('user_id', $item->getAttribute('user_id'))->value('country_code');
    }

    private function option(string $section, string $field, ?string $value): ?string
    {
        return array_column(ProfileSections::items()[$section]['fields'], 'options', 'name')[$field][$value] ?? null;
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array{ulid: ?string, name: ?string}
     */
    private function organizationValue(ProfileItem $item, array $field): array
    {
        $id = $item->getAttribute($field['columns']['id']);
        $organization = $id ? Organization::query()->find($id) : null;

        return [
            'ulid' => $organization?->ulid,
            'name' => $organization !== null ? $organization->official_name : $item->getAttribute($field['columns']['text']),
        ];
    }
}
