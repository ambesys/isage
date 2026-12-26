<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each row has a followed member or a followed organization (journals are organizations too).
        Schema::create('follows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('follower_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->unique(['follower_id', 'user_id']);
            $table->unique(['follower_id', 'organization_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follows');
    }
};
