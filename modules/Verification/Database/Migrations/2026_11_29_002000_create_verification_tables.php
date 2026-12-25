<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Claim-specific verification — docs/DATABASE_DESIGN.md §4.
| Additions: claims.method / decided_at / expiry_warned_at, requests.statement /
| more_info_requested_at, and verification_email_codes for the work-email path.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verification_requests', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('requester_user_id')->constrained('users')->restrictOnDelete();
            $table->string('subject_type', 16);              // user | organization
            $table->unsignedBigInteger('subject_id');
            $table->string('kind', 24);                      // identity_link | affiliation | credential | organization | journal | publisher
            $table->string('status', 24)->index();           // draft | submitted | under_review | more_info_requested | decided | withdrawn
            $table->text('statement')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('assigned_reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sla_due_at')->nullable();
            $table->timestamp('more_info_requested_at')->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id']);
            $table->index(['kind', 'status']);
        });

        Schema::create('verification_claims', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('verification_request_id')->constrained()->cascadeOnDelete();
            $table->string('claim_type', 32);
            $table->string('claimable_type', 191)->nullable();
            $table->unsignedBigInteger('claimable_id')->nullable();
            $table->string('claim_summary', 300);
            $table->string('status', 16)->index();           // pending | approved | rejected | more_info | revoked | expired | withdrawn
            $table->string('level', 2);                      // 0..3, O = organization
            $table->string('method', 24);                    // staff_review | work_email | rep_confirmation | orcid
            $table->text('scope_note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('review_due_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('expiry_warned_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['claimable_type', 'claimable_id']);
        });

        Schema::create('verification_evidence', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('claim_id')->constrained('verification_claims')->cascadeOnDelete();
            $table->string('evidence_type', 24);             // document | work_email | dns_txt | official_url | rep_confirmation | orcid_oauth
            $table->string('file_path', 191)->nullable();    // private disk, app-level encrypted
            $table->text('original_name_enc')->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('size')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->string('url', 500)->nullable();
            $table->text('note')->nullable();                // encrypted
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('purge_after')->nullable()->index();
            $table->timestamp('purged_at')->nullable();
            $table->timestamps();
        });

        Schema::create('verification_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('claim_id')->constrained('verification_claims')->cascadeOnDelete();
            $table->foreignId('reviewer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision', 16);                  // approve | reject | request_info | revoke
            $table->string('reason_code', 48)->nullable();
            $table->text('public_reason')->nullable();
            $table->text('internal_note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('verification_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('claim_id')->constrained('verification_claims')->cascadeOnDelete();
            $table->string('event', 48);
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['claim_id', 'created_at']);
        });

        Schema::create('verification_reason_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 48)->unique();
            $table->string('applies_to', 16);                // reject | revoke | request_info
            $table->string('label', 200);
            $table->text('member_message')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('verification_email_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('claim_id')->constrained('verification_claims')->cascadeOnDelete();
            $table->string('domain', 191);
            $table->string('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('email_domain_blocklist', function (Blueprint $table) {
            $table->id();
            $table->string('domain', 191)->unique();
            $table->string('kind', 16);                      // freemail | disposable
            $table->timestamps();
        });

        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('organization_claims', function (Blueprint $table) {
                $table->foreign('verification_request_id')->references('id')->on('verification_requests')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('organization_claims', fn (Blueprint $table) => $table->dropForeign(['verification_request_id']));
        }

        foreach (['email_domain_blocklist', 'verification_email_codes', 'verification_reason_codes', 'verification_events', 'verification_reviews', 'verification_evidence', 'verification_claims', 'verification_requests'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
