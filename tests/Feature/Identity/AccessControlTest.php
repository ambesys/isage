<?php

use Modules\Identity\Models\User;
use Modules\Platform\Models\AuditLog;

it('requires sign-in for the member area', function () {
    $this->get('/app')->assertRedirect('/login');
    $this->get('/app/profile/basics')->assertRedirect('/login');
});

it('records the last sign-in time', function () {
    $user = member(['password' => 'correct-horse-42']);
    $this->post('/login', ['email' => $user->email, 'password' => 'correct-horse-42'])->assertRedirect('/app');
    expect($user->fresh()->last_login_at)->not->toBeNull();
});

it('lets a suspended member read but not change anything', function () {
    $user = member(['status' => 'suspended']);

    $this->actingAs($user)->get('/app')->assertOk();
    $this->actingAs($user)->put('/app/profile/basics', ['given_name' => 'X', 'visibility' => 'public'])->assertForbidden();
    $this->actingAs($user)->post('/app/organizations', [])->assertForbidden();
});

it('hides the admin area from non-staff', function () {
    $this->actingAs(member())->get('/admin')->assertNotFound();
});

it('requires staff to enable two-factor authentication before using the admin area', function () {
    $user = member();
    $user->assignRole('platform_admin');

    $this->actingAs($user)->get('/admin')->assertRedirect(route('app.settings.security'));
    $this->actingAs(staff())->get('/admin')->assertOk();
});

it('keeps suspended staff out of the admin area', function () {
    $admin = staff();
    $admin->forceFill(['status' => 'suspended'])->save();

    $this->actingAs($admin)->get('/admin')->assertNotFound();
});

it('grants a staff role from the command line and audits it', function () {
    $user = member(['email' => 'first-admin@example.org']);

    $this->artisan('staff:grant', ['email' => 'first-admin@example.org', 'role' => 'super_admin'])->assertSuccessful();

    expect($user->fresh()->hasRole('super_admin'))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'staff.role_granted')->exists())->toBeTrue();

    $this->artisan('staff:grant', ['email' => 'nobody@example.org', 'role' => 'super_admin'])->assertFailed();
    $this->artisan('staff:grant', ['email' => 'first-admin@example.org', 'role' => 'king'])->assertFailed();
});

it('never serialises the e-mail address or secrets of a user', function () {
    $user = member(['email' => 'private@example.org']);
    $user->forceFill(['two_factor_secret' => encrypt('x')])->save();

    $json = User::query()->find($user->id)->toJson();

    expect($json)->not->toContain('private@example.org')
        ->and($json)->not->toContain('two_factor_secret')
        ->and($json)->not->toContain('password');
});
