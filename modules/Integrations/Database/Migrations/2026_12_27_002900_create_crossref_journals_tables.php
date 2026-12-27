<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Local copy of Crossref's list of journals: names and ISSNs only. It is replaced
| as a whole by renaming tables, so nothing may have a foreign key to it.
*/
return new class extends Migration
{
    private const TABLES = ['crossref_journals', 'crossref_journals_staging'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->unsignedBigInteger('id')->primary();    // Crossref's own number
                $table->string('title', 300);
                $table->string('publisher', 300)->nullable();
                $table->char('issn_print', 9)->nullable();
                $table->char('issn_online', 9)->nullable();

                // SQLite needs index names that are unique in the whole database.
                $table->index('title', $name.'_title');
                $table->index('issn_print', $name.'_print');
                $table->index('issn_online', $name.'_online');
                if (DB::getDriverName() === 'mysql') {
                    $table->fullText('title', $name.'_words');
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::dropIfExists($name);
        }
    }
};
