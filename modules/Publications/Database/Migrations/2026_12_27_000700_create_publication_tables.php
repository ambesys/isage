<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publications', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('short_id', 12)->unique();       // in the public address, because titles are not unique
            $table->string('slug', 100);
            $table->string('doi', 191)->unique();           // bare, lower case
            $table->string('source', 24);                   // the registry that gave the details
            $table->string('type', 24)->index();
            $table->string('title', 1000);
            $table->string('container', 500)->nullable();   // journal, book or repository
            $table->string('publisher', 300)->nullable();
            $table->unsignedSmallInteger('year')->nullable()->index();
            $table->date('published_on')->nullable();
            $table->string('volume', 50)->nullable();
            $table->string('issue', 50)->nullable();
            $table->string('pages', 50)->nullable();
            $table->string('language', 2)->nullable();
            $table->string('license', 40)->nullable();      // Creative Commons only
            $table->string('license_url', 100)->nullable();
            $table->boolean('is_retracted')->default(false);
            $table->string('role', 8)->default('author');   // editor when a book names editors only
            $table->timestamp('synced_at');
            $table->timestamps();
        });

        // Names as printed. A row is not a person here and has no page.
        Schema::create('publication_authors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('publication_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('name', 300);
            $table->string('orcid', 19)->nullable()->index();
            $table->unique(['publication_id', 'position']);
        });

        // "This is mine": what a member says, until it is confirmed (story 8).
        Schema::create('publication_claims', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('publication_id')->constrained()->cascadeOnDelete();
            $table->foreignId('publication_author_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 24)->default('self_reported');
            $table->timestamps();
            $table->unique(['publication_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publication_claims');
        Schema::dropIfExists('publication_authors');
        Schema::dropIfExists('publications');
    }
};
