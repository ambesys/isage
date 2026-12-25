<?php

use Modules\Identity\Models\User;

beforeEach(fn () => settings()->set(['registration.open' => false]));

it('refuses new accounts while sign-ups are closed', function () {
    $before = User::count();

    $this->get('/register')->assertForbidden()->assertSee('Sign-ups are closed')->assertDontSee('name="password"', false);
    $this->post('/register', ['email' => 'new@example.org', 'password' => 'correct-horse-42'])->assertForbidden();
    $this->postJson('/register', ['email' => 'new@example.org'])->assertForbidden()->assertJsonStructure(['message']);

    expect(User::count())->toBe($before);
});

it('hides every sign-up link while sign-ups are closed', function (string $page) {
    $this->get($page)->assertOk()->assertDontSee('Join free</a>', false)->assertDontSee('href="'.route('register').'"', false)
        ->assertSee(route('login'), false);
})->with(['/', '/login', '/join', '/join/organization', '/membership']);

it('still lets members sign in', function () {
    $user = member();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($user);
});

it('opens again when staff switch it on', function () {
    settings()->set(['registration.open' => true]);

    $this->get('/register')->assertOk();
    $this->get('/')->assertSee('Join free</a>', false);
});
