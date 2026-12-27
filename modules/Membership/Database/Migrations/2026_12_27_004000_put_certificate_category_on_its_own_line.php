<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The category gets its own line in the standard wording. Wording that staff
 * have changed stays as it is. Certificates are updated the next time they are
 * opened, with the same ID and issue date.
 */
return new class extends Migration
{
    private const OLD = " in the category of {category},\nand part of its worldwide community of scholars.";

    private const NEW = " in the category\n{category}\nand part of its worldwide community of scholars.";

    private const START = ['individual' => 'is a registered member of {brand}', 'organization' => 'is a registered organization member of {brand}'];

    public function up(): void
    {
        $this->change(self::OLD, self::NEW);
    }

    public function down(): void
    {
        $this->change(self::NEW, self::OLD);
    }

    private function change(string $from, string $to): void
    {
        foreach (self::START as $holder => $start) {
            DB::table('certificate_templates')->where('holder_type', $holder)->where('body_text', $start.$from)
                ->update(['body_text' => $start.$to, 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
        }
    }
};
