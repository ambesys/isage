<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Integrations\Support\IdentifierTypes;

/**
 * profile_links is replaced by linked_identifiers (PRD 6.5). Every link is
 * kept: one that does not fit its type any more becomes a website link.
 */
return new class extends Migration
{
    private const OLD_LABELS = [
        'orcid' => 'ORCID iD', 'google_scholar' => 'Google Scholar', 'scopus' => 'Scopus Author ID',
        'researchgate' => 'ResearchGate', 'linkedin' => 'LinkedIn',
    ];

    public function up(): void
    {
        foreach (DB::table('profile_links')->orderBy('id')->get() as $link) {
            $type = $link->type;
            $label = $link->label;
            $value = IdentifierTypes::person()->normalise($type, $link->url);
            $second = $value !== null && IdentifierTypes::person()->isSingle($type)
                && DB::table('linked_identifiers')->where('user_id', $link->user_id)->where('type', $type)->where('value', '!=', $value)->exists();

            if ($value === null || $second) {
                $label ??= self::OLD_LABELS[$type] ?? null;
                $type = 'website';
                $value = $link->url;
            }

            // insertOrIgnore: the same link added twice is kept once.
            DB::table('linked_identifiers')->insertOrIgnore([
                'ulid' => $link->ulid, 'user_id' => $link->user_id, 'type' => $type, 'value' => $value, 'value_hash' => hash('sha256', $value),
                'label' => $label, 'sort_order' => $link->sort_order, 'status' => 'self_reported', 'visibility' => 'public', 'source' => 'member',
                'created_at' => $link->created_at, 'updated_at' => $link->updated_at,
            ]);
        }

        Schema::drop('profile_links');
    }

    public function down(): void
    {
        Schema::create('profile_links', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->string('url', 500);
            $table->string('label', 100)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index('user_id');
        });

        foreach (DB::table('linked_identifiers')->whereNotNull('user_id')->orderBy('id')->get() as $link) {
            DB::table('profile_links')->insert([
                'ulid' => $link->ulid, 'user_id' => $link->user_id, 'type' => $link->type,
                'url' => Str::limit(IdentifierTypes::person()->url($link->type, $link->value) ?? $link->value, 500, ''),
                'label' => $link->label, 'sort_order' => $link->sort_order, 'created_at' => $link->created_at, 'updated_at' => $link->updated_at,
            ]);
        }
        DB::table('linked_identifiers')->whereNotNull('user_id')->delete();
    }
};
