<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The lower user id always comes first, so two members have one row at most.
        Schema::create('connections', function (Blueprint $table) {
            $table->foreignId('user_low_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('user_high_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('connected_at');
            $table->primary(['user_low_id', 'user_high_id']);
            $table->index('user_high_id');
        });

        // One row per direction. It also remembers when someone may ask again.
        Schema::create('connection_requests', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason', 30)->nullable();
            $table->string('status', 20);
            $table->timestamp('asked_at')->index();
            $table->timestamp('answered_at')->nullable();
            $table->unique(['requester_id', 'recipient_id']);
            $table->index(['recipient_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('connection_requests');
        Schema::dropIfExists('connections');
    }
};
