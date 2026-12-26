<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_subjects', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_area_id')->constrained();
            $table->unsignedTinyInteger('sort_order')->default(0); // 0 is the main subject
            $table->primary(['user_id', 'subject_area_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_subjects');
    }
};
