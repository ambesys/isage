<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| How many other institutions a record is related to. Search uses it to put the
| university itself before a small company with a similar name.
*/
return new class extends Migration
{
    private const TABLES = ['ror_records', 'ror_records_staging', 'ror_records_previous'];

    public function up(): void
    {
        $length = DB::getDriverName() === 'mysql' ? 'json_length' : 'json_array_length';

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->unsignedInteger('relation_count')->default(0);
                $table->index('name', $name.'_name');
            });
            DB::table($name)->update(['relation_count' => DB::raw("{$length}(relationships)")]);
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropIndex($name.'_name');
                $table->dropColumn('relation_count');
            });
        }
    }
};
