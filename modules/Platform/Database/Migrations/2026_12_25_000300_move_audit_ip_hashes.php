<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IP hashes live outside audit_logs, so they can be deleted after 90 days
 * while the audit trail itself stays append-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_log_ips', function (Blueprint $table) {
            $table->foreignId('audit_log_id')->primary()->constrained('audit_logs')->cascadeOnDelete();
            $table->string('ip_hash', 64);
            $table->timestamp('created_at')->useCurrent()->index();
        });

        DB::table('audit_log_ips')->insertUsing(
            ['audit_log_id', 'ip_hash', 'created_at'],
            DB::table('audit_logs')->whereNotNull('ip_hash')->select('id', 'ip_hash', 'created_at'),
        );

        Schema::table('audit_logs', fn (Blueprint $table) => $table->dropColumn('ip_hash'));
    }

    public function down(): void
    {
        Schema::table('audit_logs', fn (Blueprint $table) => $table->string('ip_hash', 64)->nullable());

        DB::table('audit_log_ips')->orderBy('audit_log_id')->each(
            fn (object $row) => DB::table('audit_logs')->where('id', $row->audit_log_id)->update(['ip_hash' => $row->ip_hash]),
        );

        Schema::drop('audit_log_ips');
    }
};
