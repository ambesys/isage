<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "This is to certify that" and the name are printed above the sentence. ID and
 * date are printed below it.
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
        foreach (self::WORDING as $holder => $texts) {
            DB::table('certificate_templates')->where('holder_type', $holder)->where('body_text', $texts[$from])
                ->update(['body_text' => $texts[$to], 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
        }
    }
};
