<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('linked_identifiers', function (Blueprint $table) {
            $table->string('review_note', 500)->nullable()->after('verified_by'); // why staff declined it, for the representatives
        });
    }

    public function down(): void
    {
        Schema::table('linked_identifiers', fn (Blueprint $table) => $table->dropColumn('review_note'));
    }
};
