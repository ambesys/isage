<?php

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Models\AcademicRole;
use Modules\Identity\Models\User;
use Modules\Membership\Actions\IssueMembership;
use Modules\Membership\Models\Membership;
use Modules\Organizations\Enums\OrgRole;
use Modules\Organizations\Models\Organization;
use Modules\Organizations\Models\OrganizationClaim;
use Modules\Organizations\Models\OrganizationType;
use Modules\Profiles\Models\IndividualProfile;

/**
 * A verified member with a profile and a primary academic role.
 *
 * @param  array<string, mixed>  $user
 * @param  array<string, mixed>  $profile
 */
function member(array $user = [], array $profile = []): User
{
    $u = User::factory()->create($user);
    $u->preferences()->create([]);
    $u->academicRoles()->attach(AcademicRole::query()->where('code', 'professor')->value('id'), ['is_primary' => true]);

    IndividualProfile::query()->create($profile + [
        'user_id' => $u->id,
        'username' => 'member-'.strtolower(substr($u->ulid, -10)),
        'given_name' => 'Ada',
        'family_name' => 'Lovelace',
        'display_name' => 'Ada Lovelace',
        'country_code' => 'GB',
        'visibility' => 'public',
    ]);

    return $u->fresh();
}

function staff(string $role = 'platform_admin'): User
{
    $u = member();
    $u->forceFill(['two_factor_secret' => encrypt('TESTSECRET'), 'two_factor_confirmed_at' => now()])->save();
    $u->assignRole($role);

    return $u->fresh();
}

function profileOf(User $user): IndividualProfile
{
    return IndividualProfile::query()->where('user_id', $user->id)->firstOrFail();
}

/**
 * An active (approved) organization, optionally with a representative.
 */
function organization(array $attrs = [], ?User $rep = null, OrgRole $role = OrgRole::Owner): Organization
{
    $org = Organization::query()->create($attrs + [
        'slug' => 'university-of-testing-'.strtolower(substr((string) Str::ulid(), -6)),
        'official_name' => 'University of Testing',
        'organization_type_id' => OrganizationType::query()->where('code', 'university')->value('id'),
        'country_code' => 'NL',
        'city' => 'Leiden',
        'status' => 'active',
    ]);

    if ($rep) {
        $org->representatives()->create(['user_id' => $rep->id, 'role' => $role->value, 'granted_via' => 'admin']);
    }

    return $org->fresh();
}

/** A real PNG generated in memory (GD), for upload tests. */
function fakePng(string $name = 'photo.png', int $w = 200, int $h = 200): UploadedFile
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, 31, 78, 121));
    ob_start();
    imagepng($img);
    $bytes = ob_get_clean();
    $path = tempnam(sys_get_temp_dir(), 'png');
    file_put_contents($path, $bytes);

    return new UploadedFile($path, $name, 'image/png', null, true);
}

/** A member whose membership has been issued (number allocated, certificate generated on the sync queue). */
function issuedMember(array $user = [], array $profile = []): User
{
    $u = member($user, $profile);
    app(IssueMembership::class)->forUser($u);

    return $u->fresh();
}

function membershipOf(User $user): Membership
{
    return Membership::query()->where('user_id', $user->id)->firstOrFail();
}

/** Puts a made-up record in the local copy, or changes it. */
function rorTestRecord(string $id, array $attrs = []): void
{
    $row = $attrs + ['status' => 'active', 'name' => 'Test University', 'country_code' => 'GB', 'city' => 'Testford', 'types' => ['education'], 'website' => 'https://test.example', 'aliases' => [], 'successors' => [], 'relation_count' => 0];
    DB::table('ror_records')->updateOrInsert(['ror_id' => $id], [
        'status' => $row['status'], 'name' => $row['name'], 'names_search' => implode(' | ', [$row['name'], ...$row['aliases']]),
        'types' => json_encode($row['types']), 'country_code' => $row['country_code'], 'city' => $row['city'], 'domains' => '[]',
        'links' => json_encode($row['website'] ? [['type' => 'website', 'value' => $row['website']]] : []),
        'relationships' => json_encode(array_map(fn ($s) => ['type' => 'successor', 'id' => $s, 'label' => 'x'], $row['successors'])),
        'record_hash' => hash('sha256', json_encode($row)), 'relation_count' => $row['relation_count'],
    ]);
}

/** Marks a page as claimed, with an owner. */
function claimOrganization(Organization $org, User $owner): Organization
{
    OrganizationClaim::query()->create(['organization_id' => $org->id, 'claimant_user_id' => $owner->id, 'kind' => 'existing', 'claimant_position' => 'Registrar', 'status' => 'approved']);
    $org->representatives()->create(['user_id' => $owner->id, 'role' => 'owner', 'granted_via' => 'claim']);

    return $org->fresh();
}

function fakePdf(string $body = 'Appointment letter', string $name = 'letter.pdf'): UploadedFile
{
    $pdf = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n% {$body}\ntrailer << /Root 1 0 R >>\n%%EOF";
    $path = tempnam(sys_get_temp_dir(), 'pdf');
    file_put_contents($path, $pdf);

    return new UploadedFile($path, $name, 'application/pdf', null, true);
}

/** MySQL's full-text index only sees committed rows. The next test then starts from a fresh database. */
function commitForSearch(): void
{
    if (DB::getDriverName() === 'mysql') {
        if (DB::getPdo()->inTransaction()) {
            DB::commit();
            DB::beginTransaction();
        } else {
            DB::getPdo()->beginTransaction(); // swapping tables has already committed everything
        }
        RefreshDatabaseState::$migrated = false;
    }
}

/** @return array<string, string> label => path, from the bar at the bottom of the page */
function tabBar(string $html): array
{
    preg_match('#<nav aria-label="Shortcuts".*?</nav>#s', $html, $nav);
    preg_match_all('#<(?:a href="'.preg_quote(url('/'), '#').'|button type="button" popovertarget=")([^"]*)".*?</svg>\s*([\w ]+?)\s*<#s', $nav[0] ?? '', $links);

    return array_combine($links[2], $links[1]);
}
