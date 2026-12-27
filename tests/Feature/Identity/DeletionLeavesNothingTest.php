<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Notifications\Notifications\PlatformNotice;
use Modules\Organizations\Models\OrganizationInvitation;
use Modules\Platform\Models\SupportTicket;
use Modules\Profiles\Models\ProfileContact;
use Modules\Profiles\Support\ProfileSections;

/** @return array<int, string> every table.column that still holds the marker, in any letter case */
function leftovers(string $marker): array
{
    $found = [];
    foreach (Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false) as $table) {
        foreach (DB::table($table)->get() as $row) {
            foreach ((array) $row as $column => $value) {
                if (is_string($value) && stripos($value, $marker) !== false) {
                    $found[] = "{$table}.{$column}";
                }
            }
        }
    }

    return array_values(array_unique($found));
}

beforeEach(function () {
    Storage::fake('private_documents');
    $this->user = issuedMember(['name' => 'Zyxmark Person', 'email' => 'zyxmark@example.org'], [
        'given_name' => 'Zyxmark', 'display_name' => 'Zyxmark Person', 'headline' => 'Zyxmark headline', 'bio' => 'Zyxmark bio', 'city' => 'Zyxmark city', 'username' => 'zyxmark-old',
    ]);
    $this->delete = function (): void {
        DB::table('account_deletion_requests')->insert(['ulid' => Str::ulid(), 'user_id' => $this->user->id, 'reason' => 'zyxmark moves on', 'status' => 'cooling_off', 'scheduled_for' => now()->subMinute()]);
        $this->artisan('accounts:process-data-requests')->assertSuccessful();
        expect($this->user->fresh()->anonymized_at)->not->toBeNull();
    };
});

test('a deleted account leaves its name, address and texts nowhere in the database', function () {
    $user = $this->user;
    $id = $user->id;
    $profile = profileOf($user);
    $other = member();

    $this->actingAs($user)->put('/app/profile/username', ['username' => 'zyxmark-new'])->assertSessionHasNoErrors();
    $this->post('/contact', ['name' => 'Zyxmark', 'email' => 'zyxmark@example.org', 'category' => 'general', 'subject' => 'Zyxmark asks', 'body' => 'Zyxmark would like to know more.'])->assertSessionHasNoErrors();
    Password::createToken($user);
    DB::table('account_deletion_requests')->insert(['ulid' => Str::ulid(), 'user_id' => $id, 'reason' => 'zyxmark changed their mind', 'status' => 'cancelled', 'scheduled_for' => now()]);

    foreach (['degree_name', 'institution_name_text', 'organization_name_text', 'position_title', 'title', 'name', 'description', 'issuer', 'value', 'url'] as $column) {
        foreach (array_keys(ProfileSections::items()) as $section) {
            $table = (new (ProfileSections::model($section)))->getTable();
            if (Schema::hasColumns($table, ['user_id', $column]) && $table !== 'linked_identifiers' && DB::table($table)->where('user_id', $id)->doesntExist()) {
                $row = ['user_id' => $id];
                foreach (Schema::getColumns($table) as $c) {
                    if (! $c['nullable'] && $c['default'] === null && ! $c['auto_increment'] && $c['name'] !== 'user_id') {
                        $row[$c['name']] = match (true) {
                            $c['name'] === 'ulid' => (string) Str::ulid(),
                            in_array($c['type_name'], ['integer', 'int', 'smallint', 'tinyint', 'bigint', 'year'], true) => 1,
                            in_array($c['type_name'], ['date', 'datetime', 'timestamp'], true) => '2020-01-01',
                            default => 'zyxmark',
                        };
                    }
                }
                DB::table($table)->insert([$column => 'zyxmark'] + $row);
            }
        }
    }
    tap((new ProfileContact)->forceFill(['user_id' => $id, 'type' => 'email', 'value' => 'zyxmark@home.example']))->save();

    $organization = organization();
    DB::table('organization_claims')->insert(['ulid' => Str::ulid(), 'organization_id' => $organization->id, 'claimant_user_id' => $id, 'claimant_position' => 'Zyxmark professor', 'claimant_work_email' => 'zyxmark@uni.example', 'statement' => 'Zyxmark', 'decision_reason' => 'Zyxmark was right']);
    $request = DB::table('verification_requests')->insertGetId(['ulid' => Str::ulid(), 'requester_user_id' => $id, 'subject_type' => 'user', 'subject_id' => $id, 'kind' => 'affiliation', 'status' => 'decided', 'statement' => 'Zyxmark']);
    $claim = DB::table('verification_claims')->insertGetId(['ulid' => Str::ulid(), 'verification_request_id' => $request, 'claim_type' => 'affiliation', 'claim_summary' => 'Zyxmark at work', 'scope_note' => 'Zyxmark', 'status' => 'approved', 'level' => '2', 'method' => 'staff_review']);
    DB::table('verification_evidence')->insert(['ulid' => Str::ulid(), 'claim_id' => $claim, 'evidence_type' => 'official_url', 'url' => 'https://uni.example/zyxmark', 'note' => 'zyxmark', 'purged_at' => now()]);
    DB::table('verification_reviews')->insert(['claim_id' => $claim, 'decision' => 'approve', 'public_reason' => 'Zyxmark is right', 'internal_note' => 'Zyxmark']);
    DB::table('verification_email_codes')->insert(['user_id' => $id, 'claim_id' => $claim, 'domain' => 'zyxmark.example', 'code_hash' => 'x', 'expires_at' => now()]);

    foreach (['Zyxmark Person follows you', 'Zyxmark Person would like to connect', 'You and Zyxmark Person are now connected'] as $i => $title) {
        $other->notifyNow(new PlatformNotice(['new_follower', 'connection_request', 'connection_accepted'][$i], $title, ['x']), ['database']);
    }
    $other->notifyNow(new PlatformNotice('organization_update', 'New representative', ['Zyxmark Person accepted an invitation and is now Owner of X.']), ['database']);
    $other->notifyNow(new PlatformNotice('new_follower', 'Someone else follows you', ['x']), ['database']);

    expect(count(leftovers('zyxmark')))->toBeGreaterThan(30);
    ($this->delete)();

    expect(leftovers('zyxmark'))->toBe([])
        ->and(DB::table('individual_profiles')->where('id', $profile->id)->exists())->toBeFalse()
        ->and(SupportTicket::query()->count())->toBe(0)
        ->and($other->notifications()->count())->toBe(1);
});

test('finished exports and invitations to the address are removed as well', function () {
    $this->actingAs($this->user)->post('/app/settings/data/export')->assertSessionHasNoErrors();
    OrganizationInvitation::query()->create(['organization_id' => organization()->id, 'email_enc' => 'zyxmark@example.org', 'email_hash' => OrganizationInvitation::emailHash('zyxmark@example.org'), 'role' => 'editor', 'token_hash' => str_repeat('a', 64), 'expires_at' => now()->subDay()]);
    expect(Storage::disk('private_documents')->allFiles('exports'))->toHaveCount(1);

    ($this->delete)();
    expect(Storage::disk('private_documents')->allFiles())->toBe([])->and(OrganizationInvitation::query()->count())->toBe(0);
});

test('the export contains the messages sent with the contact form', function () {
    SupportTicket::query()->create(['user_id' => $this->user->id, 'name' => 'Z', 'email' => 'zyxmark@example.org', 'category' => 'general', 'subject' => 'My question', 'body' => 'How does this work?', 'status' => 'open']);
    SupportTicket::query()->create(['user_id' => member()->id, 'name' => 'Q', 'email' => 'q@example.org', 'category' => 'general', 'subject' => 'Not mine', 'body' => 'Somebody else wrote this.', 'status' => 'open']);
    $this->actingAs($this->user)->post('/app/settings/data/export');
    $zip = new ZipArchive;
    $zip->open(Storage::disk('private_documents')->path(Storage::disk('private_documents')->allFiles('exports')[0]));
    expect($zip->getFromName('contact_messages.json'))->toContain('My question', 'zyxmark@example.org')->not->toContain('Not mine');
});

test('usernames are not written to the audit log', function () {
    $this->actingAs($this->user)->put('/app/profile/username', ['username' => 'zyxmark-new'])->assertSessionHasNoErrors();
    expect(DB::table('audit_logs')->where('action', 'profile.username_changed')->count())->toBe(1)
        ->and(DB::table('audit_logs')->pluck('changes')->implode(' '))->not->toContain('zyxmark');
});
