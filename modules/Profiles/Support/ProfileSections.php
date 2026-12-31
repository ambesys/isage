<?php

namespace Modules\Profiles\Support;

use Modules\Integrations\Support\IdentifierTypes;
use Modules\Profiles\Models\AcademicQualification;
use Modules\Profiles\Models\Award;
use Modules\Profiles\Models\OrganizationAffiliation;
use Modules\Profiles\Models\Patent;
use Modules\Profiles\Models\ProfessionalCertification;
use Modules\Profiles\Models\ProfessionalExperience;
use Modules\Profiles\Models\ProfessionalMembership;
use Modules\Profiles\Models\ProfileContact;
use Modules\Profiles\Models\ProfileItem;
use Modules\Profiles\Models\ProfileLink;
use Modules\Profiles\Models\Project;
use Modules\Profiles\Models\SupervisedThesis;
use Modules\Shared\Enums\Visibility;

/**
 * Single source of truth for profile sections: labels, default visibility,
 * and — for repeatable sections — the model and form field schema used by the
 * generic editor, validation and public rendering.
 */
final class ProfileSections
{
    /** Sections with independent visibility (PRD 3.4). Order = display order. */
    public const SECTIONS = [
        'about' => 'About',
        'roles' => 'Academic roles',
        'affiliations' => 'Current affiliations',
        'publications' => 'Publications',
        'projects' => 'Research projects',
        'patents' => 'Patents',
        'theses' => 'Theses guided',
        'experience' => 'Experience',
        'qualifications' => 'Academic qualifications',
        'certifications' => 'Professional certifications',
        'awards' => 'Awards & achievements',
        'memberships' => 'Professional memberships',
        'subjects' => 'Subjects',
        'interests' => 'Research interests',
        'links' => 'Identifiers & external profiles',
        'contact' => 'Contact',
    ];

    /** Contact details are shown to nobody, whatever the member chose earlier (owner, 2026-12-30). Members can still remove theirs. */
    public static function isShown(string $section): bool
    {
        return $section !== 'contact';
    }

    public static function defaultVisibility(string $section): Visibility
    {
        return $section === 'contact' ? Visibility::Private : Visibility::Public;
    }

    /** Lists of entries on the tabs of Edit profile. "links" has the tab "Linked IDs", "contact" is under Basics. */
    public const TABS = [
        'affiliations' => ['affiliations', 'experience', 'qualifications', 'certifications', 'awards', 'memberships'],
        'publications' => ['projects', 'patents', 'theses'],
    ];

    /** Where the member edits a section. */
    public static function editUrl(string $section): string
    {
        return '/app/profile/'.match (true) {
            $section === 'links' => 'linked-ids',
            $section === 'contact' => 'basics#contact',
            $section === 'about' => 'basics#h-basics',
            in_array($section, ['photo', 'name'], true) => 'basics#h-'.$section,
            in_array($section, ['roles', 'subjects', 'interests'], true) => 'basics#h-'.$section,
            in_array($section, ['affiliations', 'publications'], true) => $section,
            in_array($section, self::TABS['publications'], true) => 'publications#'.$section,
            default => 'affiliations#'.$section,
        };
    }

    /**
     * What a member can edit on the profile page itself. Publications have pages of their own.
     *
     * @return list<string>
     */
    public static function panels(): array
    {
        return ['photo', 'name', 'about', 'roles', 'subjects', 'interests', ...array_values(array_diff(array_keys(self::items()), ['contact']))];
    }

    public static function exists(string $section): bool
    {
        return array_key_exists($section, self::SECTIONS);
    }

    public static function isItemSection(string $section): bool
    {
        return array_key_exists($section, self::items());
    }

    /** @return class-string<ProfileItem> */
    public static function model(string $section): string
    {
        return self::items()[$section]['model'];
    }

    /**
     * Repeatable sections: model + field schema.
     *
     * Field types: text, textarea, url, identifier, contact, select, month, year, checkbox, country, organization.
     * "organization" maps to an organization picker storing either a linked
     * organization id or free text when the organization is not on the platform.
     *
     * @return array<string, array{model: class-string<ProfileItem>, label: string, help?: string, quick?: array<string, list<string>>, fields: array<int, array<string, mixed>>}>
     */
    public static function items(): array
    {
        $months = ['type' => 'month'];

        return [
            'affiliations' => [
                'model' => OrganizationAffiliation::class,
                'label' => 'Affiliation',
                'help' => 'Your institutional affiliations. An affiliation can be confirmed with a work e-mail, by the organization or by staff review.',
                'fields' => [
                    ['name' => 'organization', 'type' => 'organization', 'label' => 'Organization', 'required' => true, 'columns' => ['id' => 'organization_id', 'text' => 'organization_name_text']],
                    ['name' => 'department', 'type' => 'text', 'label' => 'Department', 'max' => 200],
                    ['name' => 'position_title', 'type' => 'text', 'label' => 'Position', 'required' => true, 'max' => 200],
                    ['name' => 'start_date', 'label' => 'From'] + $months,
                    ['name' => 'end_date', 'label' => 'Until'] + $months,
                    ['name' => 'is_current', 'type' => 'checkbox', 'label' => 'I currently hold this position'],
                ],
            ],
            'experience' => [
                'model' => ProfessionalExperience::class,
                'label' => 'Experience',
                'help' => 'Employment, teaching, research, supervision and editorial experience.',
                'fields' => [
                    ['name' => 'experience_type', 'type' => 'select', 'label' => 'Type', 'required' => true, 'options' => [
                        'employment' => 'Employment', 'teaching' => 'Teaching', 'research' => 'Research', 'supervision' => 'Research supervision',
                        'editorial' => 'Editorial', 'reviewing' => 'Peer reviewing', 'consulting' => 'Consulting',
                    ]],
                    ['name' => 'title', 'type' => 'text', 'label' => 'Title / role', 'required' => true, 'max' => 200],
                    ['name' => 'organization', 'type' => 'organization', 'label' => 'Organization', 'columns' => ['id' => 'organization_id', 'text' => 'organization_name_text']],
                    ['name' => 'start_date', 'label' => 'From'] + $months,
                    ['name' => 'end_date', 'label' => 'Until'] + $months,
                    ['name' => 'is_current', 'type' => 'checkbox', 'label' => 'Ongoing'],
                    ['name' => 'description', 'type' => 'textarea', 'label' => 'Description', 'max' => 2000],
                ],
            ],
            'qualifications' => [
                'model' => AcademicQualification::class,
                'label' => 'Qualification',
                'help' => 'Self-reported until our staff have checked your documents.',
                'fields' => [
                    ['name' => 'degree_level', 'type' => 'select', 'label' => 'Level', 'required' => true, 'options' => [
                        'doctorate' => 'Doctorate', 'masters' => "Master's", 'bachelors' => "Bachelor's", 'diploma' => 'Diploma / certificate', 'other' => 'Other',
                    ]],
                    ['name' => 'degree_name', 'type' => 'text', 'label' => 'Degree', 'required' => true, 'max' => 200],
                    ['name' => 'field_of_study', 'type' => 'text', 'label' => 'Field of study', 'max' => 200],
                    ['name' => 'institution', 'type' => 'organization', 'label' => 'University, college or other organization', 'required' => true, 'columns' => ['id' => 'institution_id', 'text' => 'institution_name_text']],
                    ['name' => 'country_code', 'type' => 'country', 'label' => 'Country'],
                    ['name' => 'start_year', 'type' => 'year', 'label' => 'Start year'],
                    ['name' => 'end_year', 'type' => 'year', 'label' => 'Completion year'],
                    ['name' => 'thesis_title', 'type' => 'text', 'label' => 'Thesis / dissertation title', 'max' => 500],
                ],
            ],
            'projects' => [
                'model' => Project::class,
                'label' => 'Research project',
                'help' => 'Add only what is public. Do not add confidential details of a project.',
                'fields' => [
                    ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'required' => true, 'max' => 500],
                    ['name' => 'role', 'type' => 'text', 'label' => 'Your role (e.g. Principal investigator)', 'max' => 150],
                    ['name' => 'organization', 'type' => 'organization', 'label' => 'University, college or other organization', 'columns' => ['id' => 'organization_id', 'text' => 'organization_name_text']],
                    ['name' => 'funder', 'type' => 'text', 'label' => 'Funded by', 'max' => 300],
                    ['name' => 'start_date', 'label' => 'From'] + $months,
                    ['name' => 'end_date', 'label' => 'Until'] + $months,
                    ['name' => 'is_current', 'type' => 'checkbox', 'label' => 'Ongoing'],
                    ['name' => 'url', 'type' => 'url', 'label' => 'Project page', 'max' => 500],
                    ['name' => 'description', 'type' => 'textarea', 'label' => 'Description', 'max' => 2000],
                ],
            ],
            'patents' => [
                'model' => Patent::class,
                'label' => 'Patent',
                'help' => 'Add a patent only after it was published. A public description of an unpublished invention can stop you from getting a patent.',
                'fields' => [
                    ['name' => 'title', 'type' => 'text', 'label' => 'Title', 'required' => true, 'max' => 500],
                    ['name' => 'status', 'type' => 'select', 'label' => 'Status', 'required' => true, 'options' => [
                        'applied' => 'Applied for', 'granted' => 'Granted', 'ended' => 'No longer in force',
                    ]],
                    ['name' => 'number', 'type' => 'text', 'label' => 'Patent or application number', 'max' => 60],
                    ['name' => 'office', 'type' => 'text', 'label' => 'Patent office (e.g. EPO, USPTO)', 'max' => 150],
                    ['name' => 'year', 'type' => 'year', 'label' => 'Year'],
                    ['name' => 'url', 'type' => 'url', 'label' => 'Page of the patent', 'max' => 500],
                ],
            ],
            'theses' => [
                'model' => SupervisedThesis::class,
                'label' => 'Thesis guided',
                'help' => "Please do not write the student's name. They have not agreed to be named on your profile.",
                'fields' => [
                    ['name' => 'title', 'type' => 'text', 'label' => 'Title of the thesis', 'required' => true, 'max' => 500],
                    ['name' => 'degree_level', 'type' => 'select', 'label' => 'Level', 'required' => true, 'options' => [
                        'doctorate' => 'Doctorate', 'masters' => "Master's", 'bachelors' => "Bachelor's", 'other' => 'Other',
                    ]],
                    ['name' => 'role', 'type' => 'select', 'label' => 'Your role', 'required' => true, 'options' => ['supervisor' => 'Supervisor', 'co_supervisor' => 'Co-supervisor']],
                    ['name' => 'institution', 'type' => 'organization', 'label' => 'University, college or other organization', 'columns' => ['id' => 'institution_id', 'text' => 'institution_name_text']],
                    ['name' => 'year', 'type' => 'year', 'label' => 'Year completed'],
                    ['name' => 'is_current', 'type' => 'checkbox', 'label' => 'In progress'],
                ],
            ],
            'certifications' => [
                'model' => ProfessionalCertification::class,
                'label' => 'Certification',
                'fields' => [
                    ['name' => 'name', 'type' => 'text', 'label' => 'Certification', 'required' => true, 'max' => 200],
                    ['name' => 'issuer', 'type' => 'text', 'label' => 'Issued by', 'required' => true, 'max' => 200],
                    ['name' => 'issued_on', 'label' => 'Issued'] + $months,
                    ['name' => 'expires_on', 'label' => 'Expires'] + $months,
                    ['name' => 'credential_url', 'type' => 'url', 'label' => 'Credential URL', 'max' => 500],
                ],
            ],
            'awards' => [
                'model' => Award::class,
                'label' => 'Award',
                'fields' => [
                    ['name' => 'title', 'type' => 'text', 'label' => 'Award', 'required' => true, 'max' => 200],
                    ['name' => 'awarding_body', 'type' => 'text', 'label' => 'Awarded by', 'max' => 200],
                    ['name' => 'year', 'type' => 'year', 'label' => 'Year'],
                    ['name' => 'description', 'type' => 'textarea', 'label' => 'Description', 'max' => 1000],
                ],
            ],
            'memberships' => [
                'model' => ProfessionalMembership::class,
                'label' => 'Membership',
                'fields' => [
                    ['name' => 'body_name', 'type' => 'text', 'label' => 'Society or association', 'required' => true, 'max' => 300],
                    ['name' => 'membership_role', 'type' => 'text', 'label' => 'Role (e.g. Fellow, Member)', 'max' => 150],
                    ['name' => 'since_year', 'type' => 'year', 'label' => 'Since'],
                ],
            ],
            'links' => [
                'model' => ProfileLink::class,
                'label' => 'Link',
                'help' => 'Links to your pages elsewhere, such as Google Scholar, ORCID or LinkedIn. All are optional. They are shown as self-reported: we check that the ID or address is well formed, not that it is yours.',
                // One-tap buttons that open the form with the type filled in.
                'quick' => ['type' => ['google_scholar', 'orcid', 'linkedin', 'researchgate', 'scopus', 'github']],
                'fields' => [
                    ['name' => 'type', 'type' => 'select', 'label' => 'Type', 'required' => true, 'options' => IdentifierTypes::person()->labels()],
                    ['name' => 'value', 'type' => 'identifier', 'label' => 'ID or address', 'required' => true, 'max' => 500, 'hints' => IdentifierTypes::person()->examples()],
                    ['name' => 'label', 'type' => 'text', 'label' => 'Label (optional)', 'max' => 100],
                    ['name' => 'visibility', 'type' => 'select', 'label' => 'Who sees this link', 'required' => true, 'default' => Visibility::Public->value,
                        'options' => array_column(Visibility::options(), 'label', 'value')],
                ],
            ],
            'contact' => [
                'model' => ProfileContact::class,
                'label' => 'Contact detail',
                'help' => 'Contact details are no longer part of a profile: nobody else sees them. You can remove yours here.',
                'fields' => [
                    ['name' => 'type', 'type' => 'select', 'label' => 'Type', 'required' => true, 'options' => ['email' => 'Public e-mail', 'phone' => 'Phone', 'office' => 'Office address']],
                    ['name' => 'value', 'type' => 'contact', 'label' => 'E-mail, phone or address', 'required' => true, 'max' => 300, 'hints' => [
                        'email' => 'name@university.edu', 'phone' => '+44 20 7946 0958. Without + and a country code, we use the country on your profile', 'office' => 'Room 2.14, Main Building, 1 University Road',
                    ]],
                ],
            ],
        ];
    }
}
