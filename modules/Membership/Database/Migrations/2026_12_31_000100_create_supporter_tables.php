<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per member: the discount code stays the same when they renew.
        Schema::create('supporters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('code', 12)->unique();
            $table->timestamp('first_checked_at')->nullable(); // a journal asked about the code: matters for refunds
            $table->timestamps();
        });

        Schema::create('supporter_payments', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('supporter_id')->constrained()->cascadeOnDelete();
            $table->string('plan', 8); // year | life
            $table->string('reference', 32)->unique(); // the payment provider's transaction ID
            $table->string('status', 16)->default('reported')->index(); // reported | confirmed | declined | ended
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable(); // empty for "life"
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamps();
        });

        // A partner journal's website uses its key to ask whether a code is valid.
        Schema::create('partner_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->char('key_hash', 64)->unique();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_keys');
        Schema::dropIfExists('supporter_payments');
        Schema::dropIfExists('supporters');
    }
};
