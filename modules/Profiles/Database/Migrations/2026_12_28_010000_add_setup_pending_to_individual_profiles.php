<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // True until the first visit to the dashboard, which then opens the setup steps once. Existing members are not sent there.
        Schema::table('individual_profiles', fn (Blueprint $table) => $table->boolean('setup_pending')->default(false));
    }

    public function down(): void
    {
        Schema::table('individual_profiles', fn (Blueprint $table) => $table->dropColumn('setup_pending'));
    }
};
