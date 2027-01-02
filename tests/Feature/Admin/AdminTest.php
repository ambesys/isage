<?php

use Modules\Identity\Database\Seeders\StaffRolesSeeder;
use Modules\Platform\Models\AuditLog;

it('shows live counts on the dashboard', function () {
    member();
    member(['status' => 'suspended']);
    member(['status' => 'anonymized']); // deleted: not an account any more

    $this->actingAs(staff())->get('/admin')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Admin/Dashboard')->where('stats.members_suspended', 1)->where('stats.members_total', 3));
});

it('lists the newest members on the dashboard, only for staff who may see members', function () {
    member([], ['country_code' => 'IN', 'display_name' => 'Newest Member']);

    $this->actingAs(staff('membership_admin'))->get('/admin')->assertInertia(fn ($page) => $page
        ->where('newMembers', fn ($list) => collect($list)->contains(fn ($m) => $m['name'] === 'Newest Member' && $m['country'] === 'India' && $m['verified'] === true)));
    foreach (array_keys(StaffRolesSeeder::ROLES) as $role) {
        $staff = staff($role);
        $this->actingAs($staff)->get('/admin')->assertInertia(fn ($page) => $page->where('newMembers', fn ($list) => ($list !== null) === $staff->can('members.view')));
    }
});

it('sorts members by a column, with empty values last, and filters by country', function () {
    $admin = staff('membership_admin');
    profileOf($admin)?->update(['country_code' => null]);
    foreach ([['Zed One', 'CH', 10, 3], ['ann two', 'DE', 90, null], ['Bob Three', 'IN', 50, 1]] as [$name, $country, $score, $daysAgo]) {
        $user = member(['last_login_at' => $daysAgo ? now()->subDays($daysAgo) : null], ['display_name' => $name, 'country_code' => $country]);
        profileOf($user)->forceFill(['completeness_score' => $score])->saveQuietly();
    }
    $names = fn (string $query) => collect($this->actingAs($admin)->get('/admin/members?'.$query)->assertOk()->inertiaPage()['props']['members']['data'])
        ->pluck('name')->intersect(['Zed One', 'ann two', 'Bob Three'])->values()->all();

    expect($names(''))->toBe(['Bob Three', 'ann two', 'Zed One'])
        ->and($names('sort=joined&dir=asc'))->toBe(['Zed One', 'ann two', 'Bob Three'])
        ->and($names('sort=name'))->toBe(['ann two', 'Bob Three', 'Zed One'])
        ->and($names('sort=country'))->toBe(['ann two', 'Bob Three', 'Zed One']) // Germany, India, Switzerland
        ->and($names('sort=country&dir=desc'))->toBe(['Zed One', 'Bob Three', 'ann two'])
        ->and($names('sort=profile'))->toBe(['ann two', 'Bob Three', 'Zed One'])
        ->and($names('sort=last_login'))->toBe(['Bob Three', 'Zed One', 'ann two'])
        ->and($names('sort=last_login&dir=asc'))->toBe(['Zed One', 'Bob Three', 'ann two'])
        ->and($names('sort=email;drop&dir=x'))->toBe(['Bob Three', 'ann two', 'Zed One'])
        ->and($names('country=IN'))->toBe(['Bob Three']);
});

it('does not sort by e-mail for staff who cannot see addresses', function () {
    $this->actingAs(staff('content_moderator'))->get('/admin/members?sort=email')->assertInertia(fn ($page) => $page->where('sort.by', 'joined'));
    $this->actingAs(staff('membership_admin'))->get('/admin/members?sort=email')->assertInertia(fn ($page) => $page->where('sort.by', 'email'));
});

it('hides member e-mail addresses from staff without the private-fields permission', function () {
    member(['email' => 'secret-member@example.org']);

    $this->actingAs(staff('content_moderator'))->get('/admin/members')
        ->assertOk()->assertDontSee('secret-member@example.org');
    $this->actingAs(staff('membership_admin'))->get('/admin/members')
        ->assertOk()->assertSee('secret-member@example.org');
});

it('suspends and restores accounts with a recorded reason', function () {
    $target = member();
    $admin = staff('membership_admin');

    $this->actingAs($admin)->put("/admin/members/{$target->ulid}/status", ['status' => 'suspended', 'reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($admin)->put("/admin/members/{$target->ulid}/status", ['status' => 'suspended', 'reason' => 'Impersonation report confirmed'])->assertSessionHasNoErrors();
    expect($target->fresh()->status->value)->toBe('suspended');

    $this->actingAs($admin)->put("/admin/members/{$target->ulid}/status", ['status' => 'active', 'reason' => 'Appeal upheld'])->assertSessionHasNoErrors();
    expect($target->fresh()->status->value)->toBe('active')
        ->and(AuditLog::query()->where('action', 'user.status_changed')->count())->toBe(2);
});

it('prevents suspending yourself or a super administrator', function () {
    $admin = staff('membership_admin');
    $super = staff('super_admin');

    $this->actingAs($admin)->put("/admin/members/{$admin->ulid}/status", ['status' => 'suspended', 'reason' => 'Testing self'])->assertSessionHasErrors('status');
    $this->actingAs($admin)->put("/admin/members/{$super->ulid}/status", ['status' => 'suspended', 'reason' => 'Testing super'])->assertSessionHasErrors('status');
});

it('lets only staff managers assign staff roles', function () {
    $target = member();

    $this->actingAs(staff('platform_admin'))->put("/admin/members/{$target->ulid}/staff-roles", ['roles' => ['super_admin']])->assertForbidden();
    $this->actingAs(staff('super_admin'))->put("/admin/members/{$target->ulid}/staff-roles", ['roles' => ['verification_officer']])->assertSessionHasNoErrors();

    expect($target->fresh()->hasRole('verification_officer'))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'staff.roles_changed')->exists())->toBeTrue();
});

it('changes the brand from the admin settings and audits it', function () {
    $this->actingAs(staff('super_admin'))->put('/admin/settings', ['values' => [
        'brand.name' => 'Example Scholarly Commons', 'brand.primary_color' => '#0B5D3B', 'brand.short_name' => 'ESC',
    ]])->assertSessionHasNoErrors();

    $this->get('/')->assertSee('Example Scholarly Commons');
    expect(id_label())->toBe('ESC ID')
        ->and(AuditLog::query()->where('action', 'settings.updated')->exists())->toBeTrue();
});

it('restricts brand settings to the brand permission', function () {
    $platformAdmin = staff('platform_admin'); // settings.general but not settings.brand

    $this->actingAs($platformAdmin)->put('/admin/settings', ['values' => ['brand.name' => 'Hijack']])->assertForbidden();
    $this->actingAs($platformAdmin)->put('/admin/settings', ['values' => ['contact.public_email' => 'hello@example.org']])->assertSessionHasNoErrors();
    $this->actingAs(staff('seo_manager'))->get('/admin/settings')->assertForbidden();

    expect(brand('name'))->not->toBe('Hijack');
});

it('rejects inaccessible brand colours', function () {
    $this->actingAs(staff('super_admin'))->put('/admin/settings', ['values' => ['brand.primary_color' => '#FFFF00']])
        ->assertSessionHasErrors('brand.primary_color');
    $this->put('/admin/settings', ['values' => ['brand.accent_color' => '#C9A227']])->assertSessionHasNoErrors(); // lines only, so no contrast rule
});

it('shows the audit log only to staff with audit permission', function () {
    $this->actingAs(staff('platform_admin'))->get('/admin/audit')->assertOk();
    $this->actingAs(staff('event_manager'))->get('/admin/audit')->assertForbidden();
});
