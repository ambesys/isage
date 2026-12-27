<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Modules\Profiles\Models\IndividualProfile;

/** Profiles of deleted accounts were only hidden, and the audit log kept usernames. */
return new class extends Migration
{
    public function up(): void
    {
        $gone = DB::table('individual_profiles')->whereIn('user_id', DB::table('users')->whereNotNull('anonymized_at')->select('id'));
        DB::table('slug_history')->where('sluggable_type', (new IndividualProfile)->getMorphClass())->whereIn('sluggable_id', (clone $gone)->pluck('id'))->delete();
        $gone->delete();
        DB::table('audit_logs')->where('action', 'profile.username_changed')->update(['changes' => null]);
    }

    public function down(): void
    {
        // Deleted on purpose.
    }
};
