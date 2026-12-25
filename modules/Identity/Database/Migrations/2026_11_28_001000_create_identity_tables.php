<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The 28 professional roles (PRD 2.1). Descriptive only: they grant no permissions.
        Schema::create('academic_roles', function (Blueprint $table) {
            $table->id();
            $table->string('code', 48)->unique();
            $table->string('name', 100);
            $table->string('role_group', 16)->index(); // researcher | educator | editorial | student | other
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('user_academic_roles', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_role_id')->constrained()->restrictOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->primary(['user_id', 'academic_role_id']);
            $table->index('academic_role_id');
        });

        // Append-only consent log (terms, privacy, indexing opt-in, …).
        Schema::create('user_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('consent_type', 48);
            $table->string('document_version', 32)->nullable();
            $table->boolean('granted');
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'consent_type']);
        });

        Schema::create('user_preferences', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('indexing_opt_in')->default(false);
            $table->boolean('show_in_directories')->default(true);
            $table->string('messaging_policy', 16)->default('connections');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_preferences');
        Schema::dropIfExists('user_consents');
        Schema::dropIfExists('user_academic_roles');
        Schema::dropIfExists('academic_roles');
    }
};
