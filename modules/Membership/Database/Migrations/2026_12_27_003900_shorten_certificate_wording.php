<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "This is to certify that", the name and the ID are printed above the sentence,
 * the date and the verification code below it. The disclaimer names the page for
 * checking a code instead of repeating the code.
 * Wording that staff have changed stays as it is. Certificates are updated the
 * next time they are opened, with the same ID and issue date.
 */
return new class extends Migration
{
    private const WORDING = [
        'individual' => [
            "This is to confirm that {member_name} is a registered member of {brand}\nin the category {category}, with {id_label} {member_id}, issued on {issue_date}.",
            "is a registered member of {brand} in the category of {category},\nand part of its worldwide community of scholars.",
        ],
        'organization' => [
            "This is to confirm that {member_name} is a registered organization member of {brand}\nin the category {category}, with {id_label} {member_id}, issued on {issue_date}.",
            "is a registered organization member of {brand} in the category of {category},\nand part of its worldwide community of scholars.",
        ],
    ];

    /** The part of the standard disclaimer before the address. */
    private const DISCLAIMER = 'Membership confirms registration with {brand} only. It is not an academic degree, licence, accreditation, ranking or endorsement, and it does not confirm the holder\'s expertise, employment or the quality of their work. Membership is free. Profile details are self-reported unless a specific item is marked as verified. Check the current status at ';

    private const ADDRESS = ['{verify_url}.', '{verify_page}.'];

    public function up(): void
    {
        $this->change(0, 1);
    }

    public function down(): void
    {
        $this->change(1, 0);
    }

    private function change(int $from, int $to): void
    {
        DB::table('certificate_templates')->where('disclaimer_text', self::DISCLAIMER.self::ADDRESS[$from])
            ->update(['disclaimer_text' => self::DISCLAIMER.self::ADDRESS[$to], 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
        foreach (self::WORDING as $holder => $texts) {
            DB::table('certificate_templates')->where('holder_type', $holder)->where('body_text', $texts[$from])
                ->update(['body_text' => $texts[$to], 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
        }
    }
};
