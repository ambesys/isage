<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            // What ROR said when it was last applied or offered, to see what is new.
            $table->json('ror_values')->nullable()->after('created_via');
        });

        Schema::create('ror_update_proposals', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('audience', 16);                     // representative | staff
            $table->string('kind', 16);                         // fields | moved | successor | retired
            $table->json('changes');
            $table->char('changes_hash', 64);
            $table->string('status', 16)->default('pending');   // pending | accepted | declined | superseded
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'changes_hash']);
            $table->index(['audience', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ror_update_proposals');
        Schema::table('organizations', fn (Blueprint $table) => $table->dropColumn('ror_values'));
    }
};
