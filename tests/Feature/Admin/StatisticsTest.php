<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Admin\Services\Statistics;
use Modules\Identity\Models\User;

test('only staff with the permission see statistics, and exports are recorded', function () {
    $this->actingAs(member())->get('/admin/statistics')->assertNotFound();
    $this->actingAs(staff('content_moderator'))->get('/admin/statistics')->assertForbidden();
    $this->actingAs(staff('platform_admin'))->get('/admin/statistics')->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Admin/Statistics')->has('groups.Members', 3)->has('registrations', 12)->where('since', null));

    $this->artisan('statistics:record')->assertSuccessful();
    $csv = $this->get('/admin/statistics/export')->assertOk()->streamedContent();
    expect($csv)->toStartWith('date,members_active,')->toContain("\n".now()->toDateString().',')
        ->and(DB::table('audit_logs')->where('action', 'statistics.exported')->count())->toBe(1);
});

test('the funnel follows new accounts by how they came', function () {
    $lead = fn (string $email, array $more = []) => DB::table('leads')->insert($more + ['ulid' => Str::ulid(), 'email' => $email, 'email_domain' => 'example.org', 'status' => 'new', 'invites_sent' => 1, 'last_invited_at' => now(), 'created_at' => now()]);
    $lead('silent@example.org');
    $lead('long-ago@example.org', ['last_invited_at' => now()->subDays(60)]);
    $lead('listed@example.org', ['invites_sent' => 0, 'last_invited_at' => null]);

    $invited = member(['email' => 'invited@example.org']);
    $lead('invited@example.org', ['status' => 'joined']);
    DB::table('individual_profiles')->where('user_id', $invited->id)->update(['completeness_score' => 60, 'visibility' => 'public']);
    $lead('work@example.org', ['user_id' => member(['email_verified_at' => null])->id]); // joined with another address
    DB::table('invited_members')->insert(['user_id' => member()->id, 'invited_by' => $invited->id, 'created_at' => now()]);
    member(['email' => 'listed@example.org']);
    member(['is_demo' => true]);
    member(['created_at' => now()->subDays(60)]);

    $this->actingAs(staff('platform_admin'))->get('/admin/statistics?days=7')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('funnel.days', 7)->where('funnel.invited', 3)
        ->where('funnel.rows.0', fn ($row) => collect($row)->only(['accounts', 'confirmed', 'started', 'public'])->all() === ['accounts' => 2, 'confirmed' => 1, 'started' => 1, 'public' => 1])
        ->where('funnel.rows.1.accounts', 1)
        ->where('funnel.rows.2.accounts', 2)); // the listed person who was never invited, and the administrator
    $this->get('/admin/statistics?days=5')->assertSessionHasErrors('days');
});

test('the search editor may look but not export', function () {
    $this->actingAs(staff('seo_manager'))->get('/admin/statistics')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canExport', false));
    $this->get('/admin/statistics/export')->assertForbidden();
});

test('totals leave out test, suspended and unverified accounts', function () {
    $before = app(Statistics::class)->now()['members_active'];
    member();
    member(['is_demo' => true]);
    member(['status' => 'suspended']);
    member(['email_verified_at' => null]);
    expect(app(Statistics::class)->now()['members_active'])->toBe($before + 1);
});

test('a member with two confirmed affiliations counts once, and an expired check does not count', function () {
    $claim = function (User $user, array $more = []): void {
        $request = DB::table('verification_requests')->insertGetId(['ulid' => Str::ulid(), 'requester_user_id' => $user->id, 'subject_type' => 'user', 'subject_id' => $user->id, 'kind' => 'affiliation', 'status' => 'decided']);
        DB::table('verification_claims')->insert(['ulid' => Str::ulid(), 'verification_request_id' => $request, 'claim_type' => 'affiliation', 'claim_summary' => 'x', 'status' => 'approved', 'level' => '2', 'method' => 'staff_review', ...$more]);
    };
    $claim($twice = member());
    $claim($twice, ['claim_type' => 'email_domain']);
    $claim(member(), ['expires_at' => now()->subDay()]);
    $claim(member(), ['status' => 'revoked']);
    expect(app(Statistics::class)->now()['members_affiliation_confirmed'])->toBe(1);
});

test('kept totals show the change, and running twice on one day keeps one row', function () {
    $this->travelTo('2027-03-01 12:00');
    $this->artisan('statistics:record');
    $this->artisan('statistics:record');
    expect(DB::table('statistics_daily')->count())->toBe(count(Statistics::METRICS));

    $this->travelTo('2027-04-02 12:00');
    member();
    $this->actingAs(staff('platform_admin'))->get('/admin/statistics')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('since', '1 Mar 2027')->where('groups.Members.0.change', 2));
});

test('new accounts are counted in the week they joined, and returning members once they sign in', function () {
    $this->travelTo('2027-03-03 12:00'); // a Wednesday
    member(['created_at' => '2027-03-01 00:00:00']);
    member(['created_at' => '2027-02-28 23:59:59']);
    member(['created_at' => '2027-01-10 12:00:00', 'last_login_at' => '2027-03-02 12:00:00']);
    member(['created_at' => '2027-01-10 12:00:00', 'last_login_at' => '2027-01-10 12:00:00']);
    $weeks = app(Statistics::class)->registrations();
    expect($weeks[11])->toBe(['week' => '1 Mar', 'total' => 1])->and($weeks[10]['total'])->toBe(1)->and($weeks[3])->toBe(['week' => '4 Jan', 'total' => 2])
        ->and(app(Statistics::class)->returning())->toBe(['joined' => 2, 'returned' => 1]);
});
