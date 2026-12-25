<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Register of every public ID ever issued (D3). Rows are never removed, so an
| ID is never reused.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_ids', function (Blueprint $table) {
            $table->id();
            $table->string('value', 16)->unique();           // uppercase, no dashes
            $table->string('kind', 16)->index();             // organization | person | credential
            $table->unsignedTinyInteger('format_version');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_ids');
    }
};
