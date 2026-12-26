<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A copy made for searching. It can be deleted and rebuilt at any time (search:rebuild). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_documents', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type', 16);          // person | organization | publication
            $table->unsignedBigInteger('entity_id');
            $table->string('audience', 8);              // public | members: each row holds only what that audience may see
            $table->string('kind', 40)->nullable();     // organization type or publication type
            $table->char('country_code', 2)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('title', 500);
            $table->text('body');
            $table->timestamp('indexed_at');

            $table->unique(['entity_type', 'entity_id', 'audience']);
            $table->index(['entity_type', 'audience', 'country_code'], 'search_documents_country');
            $table->index(['entity_type', 'audience', 'kind'], 'search_documents_kind');
            if (DB::getDriverName() === 'mysql') {
                $table->fullText(['title', 'body'], 'search_documents_text');
            }
        });

        Schema::create('search_facets', function (Blueprint $table) {
            $table->foreignId('search_document_id')->constrained()->cascadeOnDelete();
            $table->string('facet', 16);                // role | subject | organization
            $table->string('value', 191);
            $table->primary(['search_document_id', 'facet', 'value']);
            $table->index(['facet', 'value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_facets');
        Schema::dropIfExists('search_documents');
    }
};
