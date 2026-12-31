<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The member's choice. A title is printed only while its check stands, whatever this says.
        Schema::table('memberships', fn (Blueprint $table) => $table->boolean('show_title')->default(true)->after('public_name_on_verify'));
    }

    public function down(): void
    {
        Schema::table('memberships', fn (Blueprint $table) => $table->dropColumn('show_title'));
    }
};
