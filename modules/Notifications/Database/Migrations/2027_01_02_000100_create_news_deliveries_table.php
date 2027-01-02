<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Who got which issue of the news, so that nobody gets one twice.
        Schema::create('news_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('issue', 7);
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'issue']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_deliveries');
    }
};
