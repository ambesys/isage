<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Integrations\Subjects\SubjectDirectory;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subject_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('subject_areas');
            $table->unsignedTinyInteger('level');               // 1 domain, 2 field, 3 subfield, 4 topic
            $table->string('name', 191);
            $table->string('slug', 191)->unique();
            $table->string('source_record_id', 32)->unique();   // OpenAlex, for example fields/17 or T13976
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        app(SubjectDirectory::class)->load(); // deploys do not run seeders
    }

    public function down(): void
    {
        Schema::dropIfExists('subject_areas');
    }
};
