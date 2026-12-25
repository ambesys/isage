<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Platform\Services\PublicIdAllocator;
use Modules\Platform\Services\Settings;
use Modules\Shared\Enums\PublicIdKind;

/*
| Replaces sequential membership numbers with random public IDs (D3/D4).
| No real members existed at this point: test records get new IDs, and their
| PDFs must be rebuilt with `php artisan membership:regenerate-certificates`.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', fn (Blueprint $t) => $t->string('public_id', 16)->nullable()->unique()->after('membership_type_id')); // NULL while pending, then immutable
        Schema::table('membership_certificates', function (Blueprint $t) {
            $t->string('public_id', 16)->nullable()->unique()->after('ulid');
            $t->unsignedInteger('revision')->default(1)->after('template_version'); // PDF rebuilds; the ID and issue date stay
        });

        $this->reissue();

        Schema::table('membership_certificates', fn (Blueprint $t) => $t->string('public_id', 16)->nullable(false)->change());
        Schema::table('memberships', function (Blueprint $t) {
            $t->dropForeign(['number_format_id']);
            $t->dropUnique(['membership_number']);
        });
        Schema::table('memberships', fn (Blueprint $t) => $t->dropColumn(['membership_number', 'number_format_id', 'sequence_value']));
        Schema::dropIfExists('membership_number_sequences');
        Schema::dropIfExists('membership_number_formats');

        foreach (DB::table('certificate_templates')->get() as $template) {
            $new = [];
            foreach (['body_text', 'disclaimer_text'] as $field) {
                $new[$field] = str_replace(['membership number {membership_number}', '{membership_number}'], ['{id_label} {member_id}', '{member_id}'], $template->{$field});
            }
            if ($new['body_text'] !== $template->body_text || $new['disclaimer_text'] !== $template->disclaimer_text) {
                DB::table('certificate_templates')->where('id', $template->id)->update($new + ['version' => $template->version + 1]);
            }
        }

        DB::table('platform_settings')->where('key', 'membership.prefix')->delete();
        Cache::forget(Settings::CACHE_KEY);
    }

    public function down(): void
    {
        throw new RuntimeException('Issued public IDs are permanent; this migration cannot be reversed.');
    }

    private function reissue(): void
    {
        $allocator = app(PublicIdAllocator::class);

        DB::transaction(function () use ($allocator) {
            foreach (DB::table('memberships')->whereNotNull('membership_number')->orderBy('id')->get(['id', 'holder_type']) as $m) {
                $kind = $m->holder_type === 'organization' ? PublicIdKind::Organization : PublicIdKind::Person;
                DB::table('memberships')->where('id', $m->id)->update(['public_id' => $allocator->allocate($kind)]);
            }
            foreach (DB::table('membership_certificates')->orderBy('id')->pluck('id') as $id) {
                DB::table('membership_certificates')->where('id', $id)->update(['public_id' => $allocator->allocate(PublicIdKind::Credential)]);
            }
        });
    }
};
