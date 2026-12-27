<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_imports', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->string('label', 120); // where the addresses come from, in the words of the person who added them
            $table->string('method', 16); // file | text | single
            $table->string('basis', 16);  // LeadImport::BASES
            $table->json('counts');
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->string('email', 254)->unique();
            $table->string('email_domain', 190)->index();
            $table->string('name', 160)->nullable();
            $table->string('affiliation', 190)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->string('status', 16)->default('new')->index(); // new | joined
            $table->string('domain_check', 16)->nullable(); // null: not checked yet | ok | no_mail
            $table->timestamp('domain_checked_at')->nullable();
            $table->foreignId('lead_import_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('referrer_id')->nullable()->constrained('users')->nullOnDelete(); // the member who referred them
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();
            $table->index(['domain_check', 'domain_checked_at']);
        });

        // People who must never be added again. Only a keyed hash, so the list itself holds no addresses.
        Schema::create('lead_suppressions', function (Blueprint $table) {
            $table->char('email_hash', 64)->primary();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_suppressions');
        Schema::dropIfExists('leads');
        Schema::dropIfExists('lead_imports');
    }
};
