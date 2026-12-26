<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collaboration_requests', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 30)->index();
            $table->string('title', 150);
            $table->text('description');
            $table->string('expertise', 500)->nullable();
            $table->string('mode', 20);                              // remote | in_person | hybrid
            $table->char('country_code', 2)->nullable()->index();
            $table->date('deadline')->nullable();
            $table->string('visibility', 20);                        // public | members
            $table->string('status', 20);                            // pending | open | closed | returned
            $table->text('staff_note')->nullable();                  // why staff returned it, for the author
            $table->timestamp('adult_confirmed_at');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'expires_at']);
        });

        Schema::create('collaboration_request_subjects', function (Blueprint $table) {
            $table->foreignId('collaboration_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_area_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('sort_order');
            $table->primary(['collaboration_request_id', 'subject_area_id'], 'collaboration_subjects_primary');
        });

        // Members whose posts appear without a check. Kept apart from the posts, so deleting a post changes nothing here.
        Schema::create('collaboration_trusted_authors', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->timestamp('since');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collaboration_trusted_authors');
        Schema::dropIfExists('collaboration_request_subjects');
        Schema::dropIfExists('collaboration_requests');
    }
};
