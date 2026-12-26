<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $common = function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 500);
        };

        Schema::create('profile_projects', function (Blueprint $table) use ($common) {
            $common($table);
            $table->string('role', 150)->nullable();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->string('organization_name_text', 300)->nullable();
            $table->string('funder', 300)->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('is_current')->default(false);
            $table->string('url', 500)->nullable();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('profile_patents', function (Blueprint $table) use ($common) {
            $common($table);
            $table->string('status', 16);                   // applied | granted | ended
            $table->string('number', 60)->nullable();
            $table->string('office', 150)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('url', 500)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // No column for the student: they have not agreed to be named here.
        Schema::create('profile_supervised_theses', function (Blueprint $table) use ($common) {
            $common($table);
            $table->string('degree_level', 16);             // doctorate | masters | bachelors | other
            $table->string('role', 16);                     // supervisor | co_supervisor
            $table->foreignId('institution_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->string('institution_name_text', 300)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->boolean('is_current')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_supervised_theses');
        Schema::dropIfExists('profile_patents');
        Schema::dropIfExists('profile_projects');
    }
};
