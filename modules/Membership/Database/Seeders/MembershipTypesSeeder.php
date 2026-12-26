<?php

namespace Modules\Membership\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Membership\Models\MembershipType;

/**
 * Membership categories (D3). Individual codes map from academic_roles.role_group;
 * organization codes match organization_types.membership_code. Idempotent:
 * existing rows keep admin edits to name/description.
 */
class MembershipTypesSeeder extends Seeder
{
    /** code => [name, holder_type, role_group|null, sort] */
    public const TYPES = [
        'RS' => ['Researcher', 'individual', 'researcher', 10],
        'ED' => ['Educator', 'individual', 'educator', 20],
        'PR' => ['Publishing & Review', 'individual', 'editorial', 30],
        'ST' => ['Student', 'individual', 'student', 40],
        'AP' => ['Academic Professional', 'individual', 'other', 50],
        'UN' => ['University', 'organization', null, 110],
        'CO' => ['College', 'organization', null, 120],
        'SC' => ['School', 'organization', null, 130],
        'RI' => ['Research Institution', 'organization', null, 140],
        'SO' => ['Academic Society or Association', 'organization', null, 150],
        'JR' => ['Journal', 'organization', null, 160],
        'PB' => ['Publisher', 'organization', null, 170],
        'CP' => ['Company', 'organization', null, 175],
        'OR' => ['Academic Organization', 'organization', null, 180],
    ];

    public function run(): void
    {
        foreach (self::TYPES as $code => [$name, $holder, $group, $sort]) {
            MembershipType::query()->firstOrCreate(
                ['code' => $code],
                ['name' => $name, 'holder_type' => $holder, 'role_group' => $group, 'sort_order' => $sort, 'is_active' => true],
            );
        }
    }
}
