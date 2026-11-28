<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Membership & certificates — docs/DATABASE_DESIGN.md §2.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 8)->unique();
            $table->string('name', 100);
            $table->string('holder_type', 16)->index();      // individual | organization
            $table->string('role_group', 16)->nullable();    // individual types: academic_roles.role_group that maps here (D3)
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('membership_number_formats', function (Blueprint $table) {
            $table->id();
            $table->string('prefix', 16);
            $table->string('pattern', 64);                   // {PREFIX}-{CODE}-{YYYY}-{SEQ:6}
            $table->string('sequence_scope', 16);            // global_year | type_year
            $table->date('effective_from');
            $table->boolean('is_current')->default(false)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Row-locked allocator: SELECT … FOR UPDATE inside the issuing transaction.
        Schema::create('membership_number_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('scope_key', 64)->unique();       // "2026" or "RS-2026"
            $table->unsignedBigInteger('last_value')->default(0);
            $table->timestamps();
        });

        Schema::create('memberships', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('holder_type', 16);
            $table->foreignId('user_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('organization_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('membership_type_id')->constrained()->restrictOnDelete(); // frozen at issuance (D3)
            $table->string('membership_number', 40)->nullable()->unique();            // immutable; NULL while pending
            $table->foreignId('number_format_id')->nullable()->constrained('membership_number_formats')->restrictOnDelete();
            $table->unsignedBigInteger('sequence_value')->nullable();
            $table->string('status', 16)->index();           // pending | active | suspended | revoked | expired | closed
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('display_name_snapshot', 200)->nullable();
            $table->string('certificate_name_latin', 200)->nullable(); // used when the name needs a script the PDF engine cannot print
            $table->boolean('public_name_on_verify')->default(false);  // D4: off by default
            $table->timestamps();
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE memberships ADD CONSTRAINT memberships_one_holder CHECK ((user_id IS NULL) <> (organization_id IS NULL))');
        }

        Schema::create('membership_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('membership_id')->constrained()->restrictOnDelete();
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16);
            $table->string('reason_code', 48);
            $table->string('reason_text', 1000)->nullable();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['membership_id', 'created_at']);
        });

        Schema::create('certificate_templates', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name', 100);
            $table->string('holder_type', 16);
            $table->foreignId('membership_type_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->json('layout')->nullable();
            $table->text('body_text');
            $table->text('disclaimer_text');
            $table->boolean('is_active')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['holder_type', 'is_active']);
        });

        Schema::create('membership_certificates', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('membership_id')->constrained()->restrictOnDelete();
            $table->foreignId('certificate_template_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('template_version');
            $table->timestamp('issued_at');
            $table->string('status', 16)->index();           // valid | superseded | revoked
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoke_reason', 500)->nullable();
            $table->string('pdf_path', 191)->nullable();
            $table->char('pdf_sha256', 64)->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->string('name_on_certificate', 200);
            $table->string('category_on_certificate', 100);
            $table->json('roles_snapshot')->nullable();
            $table->timestamps();

            $table->index(['membership_id', 'status']);
        });

        // Public lookups, kept 90 days (abuse analytics; no raw IPs or numbers).
        Schema::create('certificate_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('membership_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('certificate_id')->nullable()->constrained('membership_certificates')->nullOnDelete();
            $table->char('lookup_key_hash', 64);
            $table->string('via', 8);                        // qr | manual | api
            $table->string('result', 16);
            $table->char('ip_hash', 64)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        foreach (['certificate_verifications', 'membership_certificates', 'certificate_templates', 'membership_status_history', 'memberships', 'membership_number_sequences', 'membership_number_formats', 'membership_types'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
