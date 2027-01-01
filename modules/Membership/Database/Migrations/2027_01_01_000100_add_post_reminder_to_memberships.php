<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            // The popup on Home that suggests a post about the membership. See Services\SharePrompts.
            $table->unsignedTinyInteger('post_reminders')->default(0);
            $table->timestamp('post_reminded_at')->nullable();
            $table->timestamp('post_reminder_ended_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('memberships', fn (Blueprint $table) => $table->dropColumn(['post_reminders', 'post_reminded_at', 'post_reminder_ended_at']));
    }
};
