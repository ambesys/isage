<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publications', function (Blueprint $table) {
            $table->string('doi', 191)->nullable()->change();   // null: a member typed the details
            $table->string('url', 500)->nullable();             // only for those
        });
    }

    public function down(): void
    {
        DB::table('publications')->whereNull('doi')->delete();
        Schema::table('publications', function (Blueprint $table) {
            $table->dropColumn('url');
            $table->string('doi', 191)->nullable(false)->change();
        });
    }
};
