<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_versions', function (Blueprint $table) {
            $table->id();
            $table->string('page', 40);
            // 0 is the draft, so a page has at most one. Published versions count from 1 and are never changed.
            $table->unsignedInteger('version')->default(0);
            $table->json('content');
            $table->boolean('legal_draft')->default(false);
            $table->string('note', 300)->nullable();
            // Raised at every save, so two people cannot overwrite each other's draft unnoticed.
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['page', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_versions');
    }
};
