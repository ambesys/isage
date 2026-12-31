<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Identity\Support\PersonTitle;

/** Titles that members typed into their name move to a field of their own. Certificates never printed them, so none changes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('individual_profiles', fn (Blueprint $table) => $table->string('title', 32)->nullable()->after('user_id'));

        DB::table('individual_profiles')->join('users', 'users.id', '=', 'individual_profiles.user_id')
            ->orderBy('individual_profiles.id')->get(['individual_profiles.id', 'user_id', 'given_name', 'family_name', 'users.name'])
            ->each(function (object $row): void {
                $name = PersonTitle::split((string) $row->given_name, $row->family_name);
                if ($name['given'] === trim((string) $row->given_name)) {
                    return;
                }
                $full = trim($name['given'].' '.$name['family']);
                DB::table('individual_profiles')->where('id', $row->id)
                    ->update(['title' => $name['title'], 'given_name' => $name['given'], 'family_name' => $name['family'], 'display_name' => $full]);
                DB::table('users')->where('id', $row->user_id)->update(['name' => $full]);
            });
    }

    public function down(): void
    {
        Schema::table('individual_profiles', fn (Blueprint $table) => $table->dropColumn('title'));
    }
};
