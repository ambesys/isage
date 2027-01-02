<?php

use Inertia\Testing\AssertableInertia;

it('sends every old settings address to its tab', function (string $old, string $new) {
    $this->actingAs(member())->get($old)->assertStatus(301)->assertRedirect($new);
})->with([
    ['/app/settings', '/app/settings/privacy'],
    ['/app/settings/security', '/app/settings/account'],
    ['/app/decisions', '/app/settings/account/decisions'],
    ['/app/profile/visibility', '/app/settings/privacy'],
    ['/app/network/blocked', '/app/settings/privacy#blocked'],
    ['/app/network/notifications', '/app/settings/notifications#network'],
]);

it('keeps every settings address closed to visitors', function (string $address) {
    $this->get($address)->assertRedirect('/login');
})->with(['/app/settings', '/app/settings/account', '/app/settings/security', '/app/settings/privacy', '/app/settings/account/decisions', '/app/network/blocked']);

it('shows the e-mail address under Account, after the password', function () {
    $user = member();

    $this->actingAs($user)->get('/app/settings/account')->assertRedirect('/user/confirm-password');
    $this->withSession(['auth.password_confirmed_at' => time()])->get('/app/settings/account')
        ->assertInertia(fn (AssertableInertia $p) => $p->component('App/Settings/Account')->where('email', $user->email)->has('methods.google'));
});

it('lets a suspended member read the settings and appeal, but not change anything', function () {
    $user = member();
    $user->forceFill(['status' => 'suspended'])->save();

    foreach (['/app/settings/privacy', '/app/settings/notifications', '/app/settings/data', '/app/settings/account/decisions'] as $page) {
        $this->actingAs($user)->get($page)->assertOk();
    }
    $this->put('/app/settings/privacy', ['accepts_connection_requests' => false])->assertForbidden();
});
