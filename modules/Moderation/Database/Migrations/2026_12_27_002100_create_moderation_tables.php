<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderation_cases', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete(); // the member it is about
            $table->string('status', 16)->default('open');                         // open | closed
            $table->boolean('is_urgent')->default(false);
            $table->string('outcome', 16)->nullable();                             // none | warn | hide | suspend
            $table->string('reason', 32)->nullable();
            $table->text('member_note')->nullable();                               // sent to the member
            $table->text('internal_note')->nullable();                             // staff only
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('lifted_at')->nullable();                            // the decision no longer applies
            $table->timestamps();
            $table->index(['status', 'is_urgent', 'id']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('content_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('moderation_cases')->cascadeOnDelete();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 32);
            $table->text('details');
            $table->json('snapshot');                                              // what the reporter could see
            $table->timestamp('created_at');
            $table->unique(['case_id', 'reporter_id']);
        });

        Schema::create('moderation_appeals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->unique()->constrained('moderation_cases')->cascadeOnDelete(); // one per decision
            $table->text('statement');
            $table->string('status', 16)->default('open');                         // open | accepted | rejected
            $table->text('note')->nullable();                                      // sent to the member
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_appeals');
        Schema::dropIfExists('content_reports');
        Schema::dropIfExists('moderation_cases');
    }
};
