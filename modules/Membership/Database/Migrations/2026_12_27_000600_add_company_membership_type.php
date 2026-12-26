<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        DB::table('membership_types')->insertOrIgnore([
            'code' => 'CP', 'name' => 'Company', 'holder_type' => 'organization', 'is_active' => true,
            'sort_order' => 175, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        // Kept: memberships may use it.
    }
};
