<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only audit trail. Stores IDs, never names/e-mails (erasure-safe).
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_type', 16); // user | admin | system
            $table->string('action', 64)->index();
            $table->string('auditable_type', 64)->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('changes')->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['auditable_type', 'auditable_id']);
            $table->index(['actor_user_id', 'created_at']);
        });

        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('disk', 32);
            $table->string('path', 512);
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->char('sha256', 64);
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('alt_text', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('slug_history', function (Blueprint $table) {
            $table->id();
            $table->string('sluggable_type', 64);
            $table->unsignedBigInteger('sluggable_id');
            $table->string('old_slug', 191);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['sluggable_type', 'old_slug']);
        });

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 150);
            $table->text('email'); // encrypted cast
            $table->string('category', 32);
            $table->string('subject', 200);
            $table->text('body');
            $table->string('status', 16)->default('open')->index();
            $table->timestamps();
        });

        Schema::table('brand_assets', function (Blueprint $table) {
            $table->foreignId('media_id')->nullable()->after('kind')->constrained('media')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('brand_assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('media_id');
        });
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('slug_history');
        Schema::dropIfExists('media');
        Schema::dropIfExists('audit_logs');
    }
};
