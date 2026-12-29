<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            // The popup on Home that suggests adding the membership to LinkedIn. See Services\LinkedInReminder.
            $table->unsignedTinyInteger('linkedin_reminders')->default(0);
            $table->timestamp('linkedin_reminded_at')->nullable();
            $table->timestamp('linkedin_reminder_ended_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('memberships', fn (Blueprint $table) => $table->dropColumn(['linkedin_reminders', 'linkedin_reminded_at', 'linkedin_reminder_ended_at']));
    }
};
