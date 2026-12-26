<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collaboration_replies', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('collaboration_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('message');
            $table->string('status', 20);                            // sent | accepted | declined | withdrawn
            $table->timestamp('adult_confirmed_at');
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
            $table->unique(['collaboration_request_id', 'user_id'], 'collaboration_replies_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collaboration_replies');
    }
};
