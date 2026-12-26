<?php

namespace Modules\Organizations\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Organizations\Models\OrganizationType;

/**
 * Reference data: organization types (PRD 2.2) with Schema.org type, the
 * membership category code (Phase 2) and type-specific profile sections.
 */
class OrganizationTypesSeeder extends Seeder
{
    public const TYPES = [
        // code => [name, schema.org type, membership code, sections]
        'university' => ['University', 'CollegeOrUniversity', 'UN', ['departments', 'research_areas', 'programs']],
        'college' => ['College', 'CollegeOrUniversity', 'CO', ['departments', 'programs']],
        'school' => ['School', 'School', 'SC', ['departments']],
        'research_institute' => ['Research Institute', 'ResearchOrganization', 'RI', ['departments', 'research_areas']],
        'research_center' => ['Research Center', 'ResearchOrganization', 'RI', ['departments', 'research_areas']],
        'laboratory' => ['Laboratory', 'ResearchOrganization', 'RI', ['research_areas']],
        'academic_society' => ['Academic Society', 'Organization', 'SO', []],
        'professional_association' => ['Professional Association', 'Organization', 'SO', []],
        'scholarly_association' => ['Scholarly Association', 'Organization', 'SO', []],
        'academic_journal' => ['Academic Journal', 'Organization', 'JR', ['journal']],
        'journal_publisher' => ['Journal Publisher', 'Organization', 'PB', ['publisher']],
        'publishing_house' => ['Academic Publishing House', 'Organization', 'PB', ['publisher']],
        'research_organization' => ['Research Organization', 'ResearchOrganization', 'RI', ['research_areas']],
        'educational_organization' => ['Educational Organization', 'EducationalOrganization', 'OR', ['departments']],
        'conference_organization' => ['Conference Organization', 'Organization', 'OR', []],
        'consortium' => ['Academic Consortium', 'Organization', 'OR', []],
        'think_tank' => ['Think Tank', 'ResearchOrganization', 'OR', ['research_areas']],
        'company' => ['Company', 'Corporation', 'CP', ['research_areas']],
        'other' => ['Other Academic Organization', 'Organization', 'OR', []],
    ];

    public function run(): void
    {
        $order = 0;
        foreach (self::TYPES as $code => [$name, $schema, $membershipCode, $sections]) {
            OrganizationType::query()->updateOrCreate(['code' => $code], [
                'name' => $name,
                'schema_org_type' => $schema,
                'membership_code' => $membershipCode,
                'profile_sections' => $sections,
                'sort_order' => $order += 10,
            ]);
        }
    }
}
