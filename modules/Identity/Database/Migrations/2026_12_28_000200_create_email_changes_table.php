<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_changes', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('old_email', 254)->index();
            $table->string('new_email', 254)->index();
            $table->string('status', 20)->default('pending'); // pending, confirmed, cancelled, undone
            $table->timestamp('expires_at'); // of the link to the new address
            $table->timestamp('undo_until')->index(); // of the link to the old address
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('undone_at')->nullable(); // "This wasn't me" was used
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_changes');
    }
};
