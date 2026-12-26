<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publication_subjects', function (Blueprint $table) {
            $table->foreignId('publication_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_area_id')->constrained();
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->primary(['publication_id', 'subject_area_id']);
        });

        // "Not mine": never suggest this DOI to this member again.
        Schema::create('publication_dismissals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('doi', 191);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'doi']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publication_dismissals');
        Schema::dropIfExists('publication_subjects');
    }
};
