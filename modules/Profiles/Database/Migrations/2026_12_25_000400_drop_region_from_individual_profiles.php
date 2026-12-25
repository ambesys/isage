<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| People store country and city only (PRD 3.4). Organizations keep their region.
| Rolling back restores the column, not its values.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('individual_profiles', fn (Blueprint $table) => $table->dropColumn('region'));
    }

    public function down(): void
    {
        Schema::table('individual_profiles', fn (Blueprint $table) => $table->string('region', 100)->nullable()->after('country_code'));
    }
};
