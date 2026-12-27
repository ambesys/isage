<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('verification_evidence', function (Blueprint $table) {
            // null = not scanned (no scanner was set up) | waiting | clean | infected
            $table->string('scan_status', 12)->nullable()->after('sha256');
            $table->timestamp('scanned_at')->nullable()->after('scan_status');
        });
    }

    public function down(): void
    {
        Schema::table('verification_evidence', fn (Blueprint $table) => $table->dropColumn(['scan_status', 'scanned_at']));
    }
};
