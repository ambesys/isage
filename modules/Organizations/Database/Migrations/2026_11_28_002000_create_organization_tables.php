<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 48)->unique();
            $table->string('name', 100);
            $table->string('schema_org_type', 48)->default('Organization');
            $table->string('membership_code', 4)->nullable(); // used by Membership in Phase 2
            $table->json('profile_sections')->nullable();      // which type-specific sections render
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('slug', 191)->unique();
            $table->string('official_name', 300);
            $table->string('short_name', 100)->nullable();
            $table->foreignId('organization_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('parent_organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->text('description')->nullable();
            $table->char('country_code', 2)->index();
            $table->string('region', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('website_url', 500)->nullable();
            $table->string('public_email', 254)->nullable();
            $table->string('address', 500)->nullable();
            $table->unsignedSmallInteger('established_year')->nullable();
            $table->foreignId('logo_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->string('status', 16)->default('pending')->index();               // pending | active | rejected | suspended
            $table->string('verification_status', 16)->default('unverified')->index(); // unverified | pending | verified | revoked
            $table->timestamp('verified_at')->nullable();
            $table->string('created_via', 16)->default('registration');               // registration | ror_import | admin
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'organization_type_id']);
        });

        Schema::create('organization_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('domain', 191)->unique();
            $table->string('verification_method', 16)->nullable(); // dns_txt | email | admin
            $table->timestamp('verified_at')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        // Authorised representatives — granted only via approved claim, invite or admin (PRD 11.4).
        Schema::create('organization_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 16); // owner | admin | editor | viewer
            $table->string('granted_via', 16); // claim | invite | admin
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('organization_claims', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('claimant_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 16)->default('new');  // new (proposed organization) | existing
            $table->string('claimant_position', 150);
            $table->string('claimant_work_email', 254)->nullable();
            $table->text('statement')->nullable();
            $table->string('status', 16)->default('submitted')->index(); // submitted | approved | rejected | withdrawn
            $table->string('decision_reason', 1000)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->unsignedBigInteger('verification_request_id')->nullable(); // Phase 2 (Verification module)
            $table->timestamps();
        });

        Schema::create('organization_departments', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_department_id')->nullable()->constrained('organization_departments')->nullOnDelete();
            $table->string('kind', 16); // faculty | school | department | centre | lab | program
            $table->string('name', 200);
            $table->string('slug', 191);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_departments');
        Schema::dropIfExists('organization_claims');
        Schema::dropIfExists('organization_members');
        Schema::dropIfExists('organization_domains');
        Schema::dropIfExists('organizations');
        Schema::dropIfExists('organization_types');
    }
};
