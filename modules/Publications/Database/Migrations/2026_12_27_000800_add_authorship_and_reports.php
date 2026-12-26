<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publication_claims', function (Blueprint $table) {
            // Set only while confirmed, so the database allows one confirmed member per author.
            $table->unsignedBigInteger('confirmed_author_id')->nullable()->unique();
            $table->string('note', 500)->nullable();        // why staff hid the entry, shown to the member
        });

        Schema::create('publication_reports', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('publication_id')->constrained()->cascadeOnDelete();
            $table->foreignId('publication_claim_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('reporter_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 16);                     // details | not_author
            $table->string('message', 2000);
            $table->string('status', 16)->default('open')->index(); // open | resolved | dismissed
            $table->string('decision_note', 500)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publication_reports');
        Schema::table('publication_claims', function (Blueprint $table) {
            $table->dropUnique(['confirmed_author_id']);
            $table->dropColumn(['confirmed_author_id', 'note']);
        });
    }
};
