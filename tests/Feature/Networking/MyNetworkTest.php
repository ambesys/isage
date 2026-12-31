<?php

use Inertia\Testing\AssertableInertia;
use Modules\Notifications\Models\NotificationPreference;

it('opens the connections and links to it from the Me menu', function () {
    $this->get('/app/network')->assertRedirect('/login');
    $user = member();
    $this->actingAs($user)->get('/app/network')->assertRedirect('/app/network/connections');
    foreach (['connections', 'following', 'collaborations'] as $tab) {
        $this->get("/app/network/{$tab}")->assertOk();
    }
    $this->get('/researchers')->assertOk()->assertSee(url('/app/network'));
});

it('shows the network choices with the other notifications, and saving some keeps the rest', function () {
    $user = member();
    $this->actingAs($user)->put('/app/settings/notifications', ['preferences' => ['welcome' => ['mail' => false, 'in_app' => false]]])->assertSessionHasNoErrors();
    $this->get('/app/settings/notifications')->assertInertia(fn (AssertableInertia $p) => $p->component('App/Settings/Notifications')
        ->where('preferences', fn ($rows) => collect($rows)->where('group', 'Network')->pluck('type')->sort()->values()->all() === ['collaboration_answer', 'collaboration_check', 'collaboration_reply', 'connection_accepted', 'connection_request', 'invite_reminder', 'new_follower']));

    $this->put('/app/settings/notifications', ['preferences' => ['connection_request' => ['mail' => false, 'in_app' => true]]])->assertSessionHasNoErrors();
    $this->get('/app/settings/notifications')->assertInertia(fn (AssertableInertia $p) => $p->where('preferences', fn ($rows) => collect($rows)->firstWhere('type', 'connection_request')['mail'] === false));
    expect(NotificationPreference::query()->where('user_id', $user->id)->where('type', 'welcome')->value('mail'))->toBeFalsy();
});
