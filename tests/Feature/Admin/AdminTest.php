<?php

use Modules\Platform\Models\AuditLog;

it('shows live counts on the dashboard', function () {
    member();
    member(['status' => 'suspended']);

    $this->actingAs(staff())->get('/admin')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Admin/Dashboard')->where('stats.members_suspended', 1)->where('stats.members_total', 3));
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
