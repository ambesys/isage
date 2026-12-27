<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Accounts at other companies that a member can sign in with. Only the number
        // of that account is kept: no address, name, picture or access token.
        Schema::create('sign_in_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20); // google
            $table->string('subject', 191);
            $table->timestamps();
            $table->unique(['provider', 'subject']);
            $table->unique(['provider', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sign_in_accounts');
    }
};
