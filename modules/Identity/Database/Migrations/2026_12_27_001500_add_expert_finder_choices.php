<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Both off: only members who say so can be found in the expert finder. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_preferences', function (Blueprint $table) {
            $table->boolean('open_to_review')->default(false)->after('show_in_directories');
            $table->boolean('open_to_expert_requests')->default(false)->after('open_to_review');
        });
    }

    public function down(): void
    {
        Schema::table('user_preferences', fn (Blueprint $table) => $table->dropColumn(['open_to_review', 'open_to_expert_requests']));
    }
};
