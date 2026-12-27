<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_certificates', function (Blueprint $table) {
            // Hash of everything printed on the PDF. Null: made before this column, so it is made again when opened.
            $table->char('design_hash', 64)->nullable()->after('pdf_sha256');
        });
    }

    public function down(): void
    {
        Schema::table('membership_certificates', fn (Blueprint $table) => $table->dropColumn('design_hash'));
    }
};
