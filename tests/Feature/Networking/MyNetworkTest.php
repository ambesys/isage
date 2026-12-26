<?php

use Inertia\Testing\AssertableInertia;
use Modules\Notifications\Models\NotificationPreference;

it('opens the connections and links to it from the main menu', function () {
    $this->get('/app/network')->assertRedirect('/login');
    $user = member();
    $this->actingAs($user)->get('/app/network')->assertRedirect('/app/network/connections');
    foreach (['connections', 'following', 'blocked', 'notifications'] as $tab) {
        $this->get("/app/network/{$tab}")->assertOk();
    }
    $this->get('/researchers')->assertOk()->assertSee(url('/app/network'));
});

it('shows only the network choices, and saving them keeps the others', function () {
    $user = member();
    $this->actingAs($user)->put('/app/settings/notifications', ['preferences' => ['welcome' => ['mail' => false, 'in_app' => false]]])->assertSessionHasNoErrors();
    $this->get('/app/network/notifications')->assertInertia(fn (AssertableInertia $p) => $p->component('App/Network/Notifications')->has('preferences', 6)
        ->where('preferences', fn ($rows) => collect($rows)->pluck('type')->sort()->values()->all() === ['collaboration_answer', 'collaboration_check', 'collaboration_reply', 'connection_accepted', 'connection_request', 'new_follower']));

    $this->put('/app/settings/notifications', ['preferences' => ['connection_request' => ['mail' => false, 'in_app' => true]]])->assertSessionHasNoErrors();
    $this->get('/app/network/notifications')->assertInertia(fn (AssertableInertia $p) => $p->where('preferences', fn ($rows) => collect($rows)->firstWhere('type', 'connection_request')['mail'] === false));
    expect(NotificationPreference::query()->where('user_id', $user->id)->where('type', 'welcome')->value('mail'))->toBeFalsy();
});
