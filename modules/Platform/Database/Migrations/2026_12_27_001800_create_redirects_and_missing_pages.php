<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('redirects', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('from_path', 191)->unique();
            $table->string('to_path', 191);
            $table->unsignedInteger('hits')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Totals per address. Who asked is not stored.
        Schema::create('missing_pages', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('path', 191)->unique();
            $table->unsignedInteger('from_own_pages')->default(0);
            $table->unsignedInteger('from_other_sites')->default(0);
            $table->unsignedInteger('from_search_engines')->default(0);
            $table->string('linked_on', 191)->nullable(); // the page of ours that has the broken link
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('last_seen_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('missing_pages');
        Schema::dropIfExists('redirects');
    }
};
