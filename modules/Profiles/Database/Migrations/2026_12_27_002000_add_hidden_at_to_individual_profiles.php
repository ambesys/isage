<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Set by staff. Until it is cleared, only the member sees the profile.
        Schema::table('individual_profiles', fn (Blueprint $table) => $table->timestamp('hidden_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('individual_profiles', fn (Blueprint $table) => $table->dropColumn('hidden_at'));
    }
};
