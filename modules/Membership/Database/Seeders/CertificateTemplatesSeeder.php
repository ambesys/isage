<?php

namespace Modules\Membership\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Membership\Models\CertificateTemplate;

/**
 * Default certificate wording. Editable in Admin → Certificate templates.
 * Wording rule: "member of"; never "certified", "accredited" or "qualified" as a claim.
 * The brand is a {brand} placeholder resolved at render time.
 */
class CertificateTemplatesSeeder extends Seeder
{
    public const DISCLAIMER = 'Membership confirms registration with {brand} only. It is not an academic degree, licence, accreditation, ranking or endorsement, and it does not confirm the holder\'s expertise, employment or the quality of their work. Membership is free. Profile details are self-reported unless a specific item is marked as verified. Check the current status at {verify_url}.';

    public function run(): void
    {
        if (! CertificateTemplate::query()->where('holder_type', 'individual')->exists()) {
            CertificateTemplate::query()->create([
                'name' => 'Individual membership (default)',
                'holder_type' => 'individual',
                'body_text' => "This is to confirm that {member_name} is a registered member of {brand}\nin the category {category}, with membership number {membership_number}, issued on {issue_date}.",
                'disclaimer_text' => self::DISCLAIMER,
                'is_active' => true,
            ]);
        }

        if (! CertificateTemplate::query()->where('holder_type', 'organization')->exists()) {
            CertificateTemplate::query()->create([
                'name' => 'Organization membership (default)',
                'holder_type' => 'organization',
                'body_text' => "This is to confirm that {member_name} is a registered organization member of {brand}\nin the category {category}, with membership number {membership_number}, issued on {issue_date}.",
                'disclaimer_text' => self::DISCLAIMER,
                'is_active' => true,
            ]);
        }
    }
}
