<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('linked_identifiers', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            // Exactly one of these is set.
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->string('value', 500);                       // normalised; ROR IDs as full URLs
            $table->char('value_hash', 64);                     // SHA-256 of value
            $table->string('label', 100)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('status', 16)->default('self_reported'); // self_reported | imported | verified | staff_reviewed
            $table->string('visibility', 16)->default('public');
            $table->string('source', 32);                       // member | oauth | registry | staff
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('exclusive_key', 80)->nullable()->unique(); // one owner per ROR ID and so on
            $table->timestamps();

            $table->unique(['user_id', 'type', 'value_hash']);
            $table->unique(['organization_id', 'type', 'value_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('linked_identifiers');
    }
};
