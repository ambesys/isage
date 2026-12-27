<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lead_imports', function (Blueprint $table) {
            $table->string('reason', 160)->nullable()->after('basis'); // "You get this because …" in the invitation
        });
        Schema::table('leads', function (Blueprint $table) {
            $table->unsignedSmallInteger('invites_sent')->default(0);
            $table->timestamp('last_invited_at')->nullable()->index();
            $table->timestamp('invite_queued_at')->nullable()->index(); // waiting to be sent
            $table->timestamp('invite_failed_at')->nullable();          // the last attempt was refused
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // account made through the link, maybe with another address
            $table->index(['status', 'invites_sent', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropIndex(['status', 'invites_sent', 'updated_at']);
            $table->dropColumn(['invites_sent', 'last_invited_at', 'invite_queued_at', 'invite_failed_at']);
        });
        Schema::table('lead_imports', fn (Blueprint $table) => $table->dropColumn('reason'));
    }
};
