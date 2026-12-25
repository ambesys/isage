<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ror_update_proposals', function (Blueprint $table) {
            $table->timestamp('asked_at')->nullable();      // when the oldest unanswered change was first put
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('escalated_at')->nullable();  // representatives did not answer: staff may decide too
        });
        DB::table('ror_update_proposals')->update(['asked_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('ror_update_proposals', fn (Blueprint $table) => $table->dropColumn(['asked_at', 'reminded_at', 'escalated_at']));
    }
};
