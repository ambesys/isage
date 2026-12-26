<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publications', function (Blueprint $table) {
            // From OpenAlex. Null means that it does not know the work, which is not the same as 0.
            $table->unsignedInteger('citations')->nullable();
            $table->dateTime('citations_checked_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('publications', function (Blueprint $table) {
            $table->dropIndex(['citations_checked_at']);
            $table->dropColumn(['citations', 'citations_checked_at']);
        });
    }
};
