<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Apart from organization_domains: that one is unique per domain and is about control of the page.
        Schema::create('organization_affiliation_domains', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('domain', 191)->index();
            $table->string('status', 16)->default('pending')->index(); // pending | approved | declined
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'domain'], 'affiliation_domains_org_domain_unique');
        });

        Schema::create('affiliation_domain_requests', function (Blueprint $table) {
            $table->foreignId('affiliation_domain_id')->constrained('organization_affiliation_domains')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['affiliation_domain_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliation_domain_requests');
        Schema::dropIfExists('organization_affiliation_domains');
    }
};
