<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Local copy of the ROR registry (CC0), replaced as a whole by renaming tables.
| Three tables of the same shape take turns, so nothing may have a foreign key to them.
*/
return new class extends Migration
{
    private const TABLES = ['ror_records', 'ror_records_staging', 'ror_records_previous'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->string('ror_id', 64)->primary();        // full URL, https://ror.org/…
                $table->string('status', 16);                   // active | inactive | withdrawn
                $table->string('name', 500);
                $table->text('names_search');                   // every name, alias and acronym
                $table->json('types');
                $table->char('country_code', 2)->nullable();
                $table->string('city', 191)->nullable();
                $table->json('domains');
                $table->json('links');
                $table->json('relationships');
                $table->char('record_hash', 64);

                // SQLite needs index names that are unique in the whole database.
                $table->index('status', $name.'_status');
                $table->index('country_code', $name.'_country');
                if (DB::getDriverName() === 'mysql') {
                    $table->fullText('names_search', $name.'_names');
                }
            });
        }

        Schema::create('ror_imports', function (Blueprint $table) {
            $table->id();
            $table->string('version', 32)->nullable()->index();
            $table->string('schema_version', 16)->nullable();
            $table->string('checksum', 80)->nullable();
            $table->string('status', 16)->index();              // running | no_change | imported | failed | blocked_schema | rolled_back
            $table->json('counts')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach ([...self::TABLES, 'ror_imports'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
