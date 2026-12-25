<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 191)->unique();
            $table->string('group', 32)->index();
            $table->string('type', 16);
            $table->text('value')->nullable();
            $table->boolean('is_public')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('brand_assets', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 32)->unique();
            $table->string('disk', 32);
            $table->string('path', 512);
            $table->string('mime', 100)->nullable();
            $table->string('alt_text', 255)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_assets');
        Schema::dropIfExists('platform_settings');
    }
};
