<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Deploys run migrations, not seeders, so a new type has to arrive this way too. */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        DB::table('organization_types')->insertOrIgnore([
            'code' => 'company', 'name' => 'Company', 'schema_org_type' => 'Corporation', 'membership_code' => 'CP',
            'profile_sections' => json_encode(['research_areas']), 'sort_order' => 175, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        // Kept: organizations may use it.
    }
};
