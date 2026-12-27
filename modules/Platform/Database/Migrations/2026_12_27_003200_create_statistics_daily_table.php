<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Totals only: no row is about one person, so nothing here has to be deleted with an account.
        Schema::create('statistics_daily', function (Blueprint $table) {
            $table->date('date');
            $table->string('metric', 40);
            $table->unsignedBigInteger('value');
            $table->primary(['date', 'metric']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('statistics_daily');
    }
};
