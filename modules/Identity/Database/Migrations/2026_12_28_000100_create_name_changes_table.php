<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Approved by staff. Printed when the PDF engine cannot draw the name itself.
            $table->string('name_latin', 200)->nullable()->after('name');
        });

        // A name is chosen at sign-up and then changes only when staff approve it.
        Schema::create('name_changes', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('previous_name', 200);
            $table->string('previous_name_latin', 200)->nullable();
            $table->string('given_name', 100);
            $table->string('family_name', 100)->nullable();
            $table->string('name_latin', 200)->nullable();
            $table->string('reason', 1000);
            $table->string('status', 16)->default('pending'); // pending | approved | declined | withdrawn
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 1000)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
        });

        // Latin names that members typed themselves were never checked: they become requests.
        DB::table('memberships')->join('users', 'users.id', '=', 'memberships.user_id')
            ->join('individual_profiles', 'individual_profiles.user_id', '=', 'users.id')
            ->whereNotNull('memberships.certificate_name_latin')->whereNull('users.anonymized_at')
            ->select('memberships.id', 'users.id as user_id', 'users.name', 'given_name', 'family_name', 'certificate_name_latin')
            ->orderBy('memberships.id')->get()->each(function (object $row): void {
                DB::table('name_changes')->insert([
                    'ulid' => (string) Str::ulid(), 'user_id' => $row->user_id, 'previous_name' => $row->name,
                    'given_name' => $row->given_name, 'family_name' => $row->family_name, 'name_latin' => $row->certificate_name_latin,
                    'reason' => 'Entered on the membership page before names needed approval.', 'created_at' => now(), 'updated_at' => now(),
                ]);
            });
        DB::table('memberships')->whereNotNull('user_id')->update(['certificate_name_latin' => null]);
    }

    public function down(): void
    {
        Schema::dropIfExists('name_changes');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('name_latin'));
    }
};
