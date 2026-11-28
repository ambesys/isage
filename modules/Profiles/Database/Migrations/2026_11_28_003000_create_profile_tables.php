<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('individual_profiles', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('username', 64)->unique(); // public slug: /profile/{username}
            $table->string('given_name', 100);
            $table->string('family_name', 100)->nullable();
            $table->string('display_name', 200);
            $table->string('headline', 220)->nullable();
            $table->text('bio')->nullable();
            $table->foreignId('photo_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->char('country_code', 2)->nullable()->index();
            $table->string('region', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->char('primary_language', 2)->nullable();
            $table->string('visibility', 16)->default('public'); // whole-profile visibility
            $table->unsignedTinyInteger('completeness_score')->default(0);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('profile_section_visibility', function (Blueprint $table) {
            $table->foreignId('profile_id')->constrained('individual_profiles')->cascadeOnDelete();
            $table->string('section', 32);
            $table->string('visibility', 16);
            $table->primary(['profile_id', 'section']);
        });

        // Person ↔ organization affiliation (what Level 2 verification confirms in Phase 2).
        Schema::create('organization_affiliations', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->string('organization_name_text', 300)->nullable();
            $table->string('department', 200)->nullable();
            $table->string('position_title', 200);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('is_current')->default(true);
            $table->string('verification_status', 16)->default('self_declared');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['organization_id', 'is_current']);
            $table->index('user_id');
        });

        Schema::create('professional_experiences', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('experience_type', 16); // employment | teaching | research | supervision | editorial | reviewing | consulting
            $table->string('title', 200);
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->string('organization_name_text', 300)->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('is_current')->default(false);
            $table->text('description')->nullable();
            $table->string('verification_status', 16)->default('self_declared');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['user_id', 'experience_type']);
        });

        Schema::create('academic_qualifications', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('degree_level', 16); // doctorate | masters | bachelors | diploma | other
            $table->string('degree_name', 200);
            $table->string('field_of_study', 200)->nullable();
            $table->foreignId('institution_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->string('institution_name_text', 300)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->unsignedSmallInteger('start_year')->nullable();
            $table->unsignedSmallInteger('end_year')->nullable();
            $table->string('thesis_title', 500)->nullable();
            $table->string('verification_status', 16)->default('self_declared');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index('user_id');
        });

        Schema::create('professional_certifications', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 200);
            $table->string('issuer', 200);
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('credential_url', 500)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index('user_id');
        });

        Schema::create('awards', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->string('awarding_body', 200)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index('user_id');
        });

        Schema::create('professional_memberships', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('body_name', 300);
            $table->string('membership_role', 150)->nullable();
            $table->unsignedSmallInteger('since_year')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index('user_id');
        });

        // External academic profiles (ORCID entered manually is "self-reported" until OAuth in Phase 3).
        Schema::create('profile_links', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32); // orcid | google_scholar | scopus | researchgate | linkedin | website | other
            $table->string('url', 500);
            $table->string('label', 100)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index('user_id');
        });

        Schema::create('profile_contacts', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16); // email | phone | office
            $table->text('value'); // encrypted cast
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index('user_id');
        });

        Schema::create('research_interests', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->unsignedInteger('usage_count')->default(0);
            $table->timestamps();
        });

        Schema::create('profile_research_interests', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('research_interest_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->primary(['user_id', 'research_interest_id']);
            $table->index('research_interest_id');
        });
    }

    public function down(): void
    {
        foreach (['profile_research_interests', 'research_interests', 'profile_contacts', 'profile_links', 'professional_memberships', 'awards', 'professional_certifications', 'academic_qualifications', 'professional_experiences', 'organization_affiliations', 'profile_section_visibility', 'individual_profiles'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
